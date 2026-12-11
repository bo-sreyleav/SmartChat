import { api, beacon } from "./api.js";
import { $, avatarHtml, esc, fmtDuration } from "./util.js";
import { ringtone, toast, desktopNotify } from "./ui.js";

const RING_TIMEOUT_MS = 45000;

/**
 * WebRTC voice & video calls.
 *
 * Signaling (who calls whom, SDP offer/answer, ICE candidates) goes through
 * Laravel: we POST to /ajax/calls/... and the other browser receives a
 * "call.signal" event over Reverb. Audio/video then flows peer-to-peer.
 */
export class CallManager {
    constructor({ iceServers, getPeerForConversation }) {
        this.iceServers = iceServers;
        this.getPeerForConversation = getPeerForConversation;
        this.reset();
        window.addEventListener("beforeunload", () => {
            if (this.call) beacon(`/ajax/calls/${this.call.id}/end`);
        });
    }

    reset() {
        this.call = null;
        this.peer = null;
        this.role = null;
        this.pc = null;
        this.localStream = null;
        this.pendingCandidates = [];
        this.muted = false;
        this.cameraOff = false;
        this.facing = "user";
        this.connectedAt = null;
        this.attempt = null;
        clearInterval(this.timer);
        clearTimeout(this.ringTimeout);
        this.stopRing?.();
        this.stopRing = null;
    }

    get busy() {
        return !!this.call;
    }

    /* ---------------- Outgoing ---------------- */

    async start(conversationId, type) {
        if (this.busy) return toast("You are already in a call.");
        const peer = this.getPeerForConversation(conversationId);
        if (!peer) return toast("Open a chat first.");
        if (!window.Echo)
            return toast(
                "Calls need the real-time server. Start it with: php artisan reverb:start",
                "error",
                7000,
            );

        this.role = "caller";
        this.peer = peer;
        const attempt = (this.attempt = Symbol("call"));
        this.render(type, "Calling…", { ringing: true });

        try {
            await this.getMedia(type);
            if (this.attempt !== attempt)
                return this.localStream?.getTracks().forEach((t) => t.stop());
            this.attachLocal();
            const res = await api("POST", "/ajax/calls", {
                conversation_id: conversationId,
                type,
            });
            if (this.attempt !== attempt) {
                // The user hung up while we were still setting up.
                return api("POST", `/ajax/calls/${res.call.id}/end`).catch(
                    () => {},
                );
            }
            this.call = res.call;
            this.stopRing = ringtone(true);
            this.ringTimeout = setTimeout(
                () => this.hangUp("missed"),
                RING_TIMEOUT_MS,
            );
        } catch (e) {
            toast(e.message, "error", 6000);
            this.cleanup();
        }
    }

    /* ---------------- Incoming ---------------- */

    async handle(payload) {
        switch (payload.event) {
            case "invite":
                return this.onInvite(payload);
            case "accepted":
                return this.onAccepted(payload.call);
            case "rejected":
                if (this.call?.id === payload.call.id) {
                    toast(`${this.peer?.name ?? "They"} declined the call.`);
                    this.cleanup();
                }
                return;
            case "ended":
                if (this.call?.id === payload.call.id) {
                    toast(
                        payload.call.status === "ended"
                            ? "Call ended."
                            : "Call cancelled.",
                    );
                    this.cleanup();
                }
                return;
            case "signal":
                if (this.call?.id === payload.call_id)
                    return this.onSignal(payload.kind, payload.data);
        }
    }

    onInvite({ call, from }) {
        if (this.busy) return; // server already blocks this, but be safe
        this.call = call;
        this.peer = from;
        this.role = "callee";
        this.render(call.type, `Incoming ${call.type} call`, {
            incoming: true,
            ringing: true,
        });
        this.stopRing = ringtone(false);
        desktopNotify(`${from.name} is calling`, `Incoming ${call.type} call`);
        // If the caller gives up, they send "ended"; this is a local safety net.
        this.ringTimeout = setTimeout(
            () => this.call?.status === "ringing" && this.cleanup(),
            RING_TIMEOUT_MS + 5000,
        );
    }

    async accept() {
        const call = this.call;
        this.stopRing?.();
        this.setStatus("Connecting…");
        this.showControls();
        try {
            await this.getMedia(call.type);
            this.attachLocal();
            await api("POST", `/ajax/calls/${call.id}/accept`);
            this.call.status = "ongoing";
            clearTimeout(this.ringTimeout);
            // Now we wait for the caller's offer (see onSignal).
        } catch (e) {
            toast(e.message, "error", 6000);
            api("POST", `/ajax/calls/${call.id}/reject`).catch(() => {});
            this.cleanup();
        }
    }

    async reject() {
        const id = this.call?.id;
        this.cleanup();
        if (id) await api("POST", `/ajax/calls/${id}/reject`).catch(() => {});
    }

    /* ---------------- WebRTC negotiation ---------------- */

    async onAccepted(call) {
        if (this.call?.id !== call.id || this.role !== "caller") return;
        this.call = call;
        this.stopRing?.();
        clearTimeout(this.ringTimeout);
        this.setStatus("Connecting…");
        this.createPeer();
        const offer = await this.pc.createOffer();
        await this.pc.setLocalDescription(offer);
        this.send("offer", { type: offer.type, sdp: offer.sdp });
    }

    async onSignal(kind, data) {
        try {
            if (kind === "offer") {
                if (!this.pc) this.createPeer();
                await this.pc.setRemoteDescription(data);
                await this.flushCandidates();
                const answer = await this.pc.createAnswer();
                await this.pc.setLocalDescription(answer);
                this.send("answer", { type: answer.type, sdp: answer.sdp });
            } else if (kind === "answer") {
                await this.pc.setRemoteDescription(data);
                await this.flushCandidates();
            } else if (kind === "candidate") {
                // Candidates can arrive before the offer/answer is applied: queue them.
                if (this.pc?.remoteDescription)
                    await this.pc.addIceCandidate(data);
                else this.pendingCandidates.push(data);
            } else if (kind === "media-state") {
                const note = $("#cam-off-note");
                if (note) note.hidden = !data.cameraOff;
            }
        } catch (e) {
            console.error("WebRTC signaling error", e);
        }
    }

    async flushCandidates() {
        for (const c of this.pendingCandidates.splice(0)) {
            await this.pc
                .addIceCandidate(c)
                .catch((e) => console.warn("ICE candidate rejected", e));
        }
    }

    createPeer() {
        this.pc = new RTCPeerConnection({ iceServers: this.iceServers });
        this.localStream
            .getTracks()
            .forEach((t) => this.pc.addTrack(t, this.localStream));

        this.pc.onicecandidate = (e) => {
            if (e.candidate) this.send("candidate", e.candidate.toJSON());
        };

        this.pc.ontrack = (e) => {
            const remote = $("#remote-media");
            if (remote && remote.srcObject !== e.streams[0]) {
                remote.srcObject = e.streams[0];
                remote.play?.().catch(() => {});
            }
        };

        this.pc.onconnectionstatechange = () => {
            const s = this.pc?.connectionState;
            if (s === "connected") this.onConnected();
            if (s === "disconnected") this.setStatus("Reconnecting…");
            if (s === "failed") {
                toast(
                    "The call could not connect. Between different networks you need a TURN server (see README).",
                    "error",
                    8000,
                );
                this.hangUp();
            }
        };
    }

    onConnected() {
        if (this.connectedAt)
            return this.setStatus(
                fmtDuration((Date.now() - this.connectedAt) / 1000),
            );
        this.connectedAt = Date.now();
        this.prioritizeAudio();
        $(".call-screen")?.classList.remove("not-connected", "call-ring");
        const tick = () =>
            this.setStatus(fmtDuration((Date.now() - this.connectedAt) / 1000));
        tick();
        this.timer = setInterval(tick, 1000);
    }

    // Voice gets network priority and a good bitrate, so video never makes speech choppy.
    prioritizeAudio() {
        this.pc?.getSenders().forEach((sender) => {
            if (sender.track?.kind !== "audio") return;
            const params = sender.getParameters();
            if (!params.encodings?.length) params.encodings = [{}];
            params.encodings.forEach((enc) => {
                enc.priority = "high";
                enc.networkPriority = "high";
                enc.maxBitrate = 64000;
            });
            sender
                .setParameters(params)
                .catch((e) => console.warn("Audio priority not applied", e));
        });
    }

    send(kind, data) {
        if (!this.call) return;
        api("POST", `/ajax/calls/${this.call.id}/signal`, { kind, data }).catch(
            (e) => console.warn("signal failed", e.message),
        );
    }

    /* ---------------- Media ---------------- */

    async getMedia(type) {
        if (!window.isSecureContext) {
            throw new Error(
                "Microphone/camera only work on https:// or http://localhost. Open the app via localhost (see README).",
            );
        }
        if (!navigator.mediaDevices?.getUserMedia)
            throw new Error("This browser does not support calls.");

        const audio = {
            echoCancellation: true,
            noiseSuppression: true,
            autoGainControl: true,
            channelCount: { ideal: 1 },
            sampleRate: { ideal: 48000 },
        };
        try {
            this.localStream = await navigator.mediaDevices.getUserMedia({
                audio,
                video:
                    type === "video"
                        ? {
                              facingMode: this.facing,
                              width: { ideal: 1280 },
                              height: { ideal: 720 },
                          }
                        : false,
            });
        } catch (e) {
            if (type === "video" && e.name !== "NotAllowedError") {
                // No camera (or it is busy): continue with audio only.
                this.localStream = await navigator.mediaDevices.getUserMedia({
                    audio,
                });
                this.cameraOff = true;
                toast("Camera unavailable — continuing with audio only.");
            } else {
                throw new Error(
                    e.name === "NotAllowedError"
                        ? "Microphone/camera permission was blocked. Allow it in the address bar and try again."
                        : `Could not access microphone/camera (${e.name}).`,
                );
            }
        }
    }

    attachLocal() {
        const v = $("#local-video");
        if (v && this.localStream) {
            v.srcObject = this.localStream;
            v.hidden =
                this.cameraOff || !this.localStream.getVideoTracks().length;
        }
        this.syncButtons();
    }

    toggleMute() {
        this.muted = !this.muted;
        this.localStream
            ?.getAudioTracks()
            .forEach((t) => (t.enabled = !this.muted));
        this.syncButtons();
    }

    toggleCamera() {
        const tracks = this.localStream?.getVideoTracks() ?? [];
        if (!tracks.length) return toast("No camera is available.");
        this.cameraOff = !this.cameraOff;
        tracks.forEach((t) => (t.enabled = !this.cameraOff));
        $("#local-video").hidden = this.cameraOff;
        this.send("media-state", { cameraOff: this.cameraOff });
        this.syncButtons();
    }

    async switchCamera() {
        const old = this.localStream?.getVideoTracks()[0];
        if (!old) return;
        this.facing = this.facing === "user" ? "environment" : "user";
        try {
            const stream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: { exact: this.facing } },
            });
            const track = stream.getVideoTracks()[0];
            await this.pc
                ?.getSenders()
                .find((s) => s.track?.kind === "video")
                ?.replaceTrack(track);
            this.localStream.removeTrack(old);
            old.stop();
            this.localStream.addTrack(track);
            $("#local-video").srcObject = this.localStream;
            $("#local-video").classList.toggle(
                "env",
                this.facing === "environment",
            );
        } catch {
            this.facing = this.facing === "user" ? "environment" : "user";
            toast("This device has only one camera.");
        }
    }

    async hangUp(reason = null) {
        const id = this.call?.id;
        this.cleanup();
        if (id)
            await api(
                "POST",
                `/ajax/calls/${id}/end`,
                reason ? { reason } : {},
            ).catch(() => {});
    }

    cleanup() {
        this.localStream?.getTracks().forEach((t) => t.stop());
        this.pc?.close();
        $(".call-screen")?.remove();
        this.reset();
    }

    /* ---------------- UI ---------------- */

    render(type, status, { incoming = false, ringing = false } = {}) {
        $(".call-screen")?.remove();
        const video = type === "video";
        const el = document.createElement("div");
        el.className = `call-screen ${video ? "is-video" : ""} not-connected ${ringing ? "call-ring" : ""}`;
        el.setAttribute("role", "dialog");
        el.setAttribute("aria-label", `${type} call with ${this.peer.name}`);
        el.innerHTML = `
            ${
                video
                    ? `<video id="remote-media" class="remote-video" autoplay playsinline></video>
                       <div class="cam-off-note" id="cam-off-note" hidden><span><i class="bi bi-camera-video-off"></i> Camera is off</span></div>
                       <video id="local-video" class="local-video" autoplay playsinline muted></video>`
                    : '<audio id="remote-media" autoplay></audio>'
            }
            <div class="call-top">
                ${avatarHtml(this.peer)}
                <h2>${esc(this.peer.name)}</h2>
                <p id="call-status">${esc(status)}</p>
            </div>
            <div>
                <div class="call-controls" id="call-incoming" ${incoming ? "" : "hidden"}>
                    <button class="call-btn end" data-call="reject" title="Decline"><i class="bi bi-telephone-x-fill"></i></button>
                    <button class="call-btn accept" data-call="accept" title="Accept"><i class="bi ${video ? "bi-camera-video-fill" : "bi-telephone-fill"}"></i></button>
                </div>
                <div class="call-controls" id="call-active" ${incoming ? "hidden" : ""}>
                    <button class="call-btn" data-call="mute" title="Mute microphone"><i class="bi bi-mic-fill"></i></button>
                    ${
                        video
                            ? `<button class="call-btn" data-call="camera" title="Turn camera off"><i class="bi bi-camera-video-fill"></i></button>
                               <button class="call-btn" data-call="flip" title="Switch camera"><i class="bi bi-arrow-repeat"></i></button>`
                            : ""
                    }
                    <button class="call-btn end" data-call="end" title="End call"><i class="bi bi-telephone-x-fill"></i></button>
                </div>
            </div>`;

        el.addEventListener("click", (e) => {
            const action = e.target.closest("[data-call]")?.dataset.call;
            if (action === "accept") this.accept();
            if (action === "reject") this.reject();
            if (action === "end") this.hangUp();
            if (action === "mute") this.toggleMute();
            if (action === "camera") this.toggleCamera();
            if (action === "flip") this.switchCamera();
        });
        document.body.appendChild(el);
    }

    showControls() {
        $("#call-incoming")?.setAttribute("hidden", "");
        $("#call-active")?.removeAttribute("hidden");
    }

    setStatus(text) {
        const s = $("#call-status");
        if (s) s.textContent = text;
    }

    syncButtons() {
        const mute = $('[data-call="mute"]');
        if (mute) {
            mute.classList.toggle("off", this.muted);
            mute.innerHTML = `<i class="bi ${this.muted ? "bi-mic-mute-fill" : "bi-mic-fill"}"></i>`;
            mute.title = this.muted ? "Unmute microphone" : "Mute microphone";
        }
        const cam = $('[data-call="camera"]');
        if (cam) {
            cam.classList.toggle("off", this.cameraOff);
            cam.innerHTML = `<i class="bi ${this.cameraOff ? "bi-camera-video-off-fill" : "bi-camera-video-fill"}"></i>`;
            cam.title = this.cameraOff ? "Turn camera on" : "Turn camera off";
        }
    }
}
