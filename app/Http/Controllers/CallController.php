<?php

namespace App\Http\Controllers;

use App\Events\CallSignal;
use App\Models\CallLog;
use App\Models\Conversation;
use App\Services\MessageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Call lifecycle + WebRTC signaling relay.
 *
 * Flow: caller POST /calls → callee gets "invite" → callee POST accept →
 * caller gets "accepted" and sends an SDP offer via /signal → callee answers
 * via /signal → both sides exchange ICE candidates via /signal.
 * Media itself flows directly between browsers (peer-to-peer), not through Laravel.
 */
class CallController extends Controller
{
    private const RING_TIMEOUT_SECONDS = 45;

    public function __construct(private MessageService $messages) {}

    public function start(Request $request): JsonResponse
    {
        $data = $request->validate([
            'conversation_id' => ['required', 'integer', 'exists:conversations,id'],
            'type' => ['required', 'in:voice,video'],
        ]);

        $user = $request->user();
        $conversation = Conversation::with('participants')->findOrFail($data['conversation_id']);
        $this->authorize('view', $conversation);

        $callee = $conversation->otherParticipant($user);
        abort_unless($callee, 422, 'There is nobody to call in this chat.');

        $this->expireStaleCalls();

        $busy = CallLog::whereIn('status', ['ringing', 'ongoing'])
            ->where(fn ($q) => $q->whereIn('caller_id', [$user->id, $callee->id])->orWhereIn('callee_id', [$user->id, $callee->id]))
            ->exists();
        if ($busy) {
            return response()->json(['message' => $callee->name.' is on another call. Try again in a moment.'], 409);
        }

        $call = CallLog::create([
            'conversation_id' => $conversation->id,
            'caller_id' => $user->id,
            'callee_id' => $callee->id,
            'type' => $data['type'],
            'status' => 'ringing',
        ]);

        try {
            $this->signalTo($callee->id, [
                'event' => 'invite',
                'call' => $this->callPayload($call),
                'from' => $user->toPublicArray(),
            ]);
        } catch (\Throwable $e) {
            $call->delete();
            throw $e;
        }

        return response()->json(['call' => $this->callPayload($call), 'peer' => $callee->toPublicArray()], 201);
    }

    public function accept(Request $request, CallLog $call): JsonResponse
    {
        abort_unless($call->callee_id === $request->user()->id, 403);
        if ($call->status !== 'ringing') {
            return response()->json(['message' => 'This call has already ended.'], 409);
        }

        $call->update(['status' => 'ongoing', 'answered_at' => now()]);
        $this->signalTo($call->caller_id, ['event' => 'accepted', 'call' => $this->callPayload($call)]);

        return response()->json(['call' => $this->callPayload($call), 'peer' => $call->caller->toPublicArray()]);
    }

    public function reject(Request $request, CallLog $call): JsonResponse
    {
        abort_unless($call->callee_id === $request->user()->id, 403);
        if ($call->status !== 'ringing') {
            return response()->json(['call' => $this->callPayload($call)]);
        }

        $call->update(['status' => 'rejected', 'ended_at' => now()]);
        $this->signalTo($call->caller_id, ['event' => 'rejected', 'call' => $this->callPayload($call)]);
        $this->record($call, 'Declined '.$call->type.' call');

        return response()->json(['call' => $this->callPayload($call)]);
    }

    /** Hang up, cancel while ringing, or report "no answer" (reason=missed). */
    public function end(Request $request, CallLog $call): JsonResponse
    {
        $user = $request->user();
        abort_unless($call->involves($user), 403);

        if (! $call->isActive()) {
            return response()->json(['call' => $this->callPayload($call)]);
        }

        if ($call->status === 'ongoing') {
            $duration = (int) $call->answered_at->diffInSeconds(now(), true);
            $call->update(['status' => 'ended', 'ended_at' => now(), 'duration' => $duration]);
            $label = ucfirst($call->type).' call · '.gmdate($duration >= 3600 ? 'G:i:s' : 'i:s', $duration);
        } else {
            $missed = $request->input('reason') === 'missed';
            $call->update(['status' => $missed ? 'missed' : 'cancelled', 'ended_at' => now()]);
            $label = ($missed ? 'Missed ' : 'Cancelled ').$call->type.' call';
        }

        $this->signalTo($call->otherUserId($user), ['event' => 'ended', 'call' => $this->callPayload($call)]);
        $this->record($call, $label);

        return response()->json(['call' => $this->callPayload($call)]);
    }

    /** Relay WebRTC data (offer / answer / ICE candidate / camera-mic state) to the other person. */
    public function signal(Request $request, CallLog $call): JsonResponse
    {
        $user = $request->user();
        abort_unless($call->involves($user), 403);
        abort_unless($call->isActive(), 409, 'This call has ended.');

        $data = $request->validate([
            'kind' => ['required', 'in:offer,answer,candidate,media-state'],
            'data' => ['required', 'array'],
        ]);

        $this->signalTo($call->otherUserId($user), [
            'event' => 'signal',
            'call_id' => $call->id,
            'kind' => $data['kind'],
            'data' => $data['data'],
        ]);

        return response()->json(['ok' => true]);
    }

    private function signalTo(int $userId, array $payload): void
    {
        try {
            broadcast(new CallSignal($userId, $payload));
        } catch (\Throwable $e) {
            report($e);
            // Calls cannot work without the WebSocket server, so say so clearly.
            abort(503, 'Calls need the real-time server. Start it with: php artisan reverb:start');
        }
    }

    private function record(CallLog $call, string $text): void
    {
        $this->messages->callRecord($call->conversation, $call->caller, $text);
    }

    private function callPayload(CallLog $call): array
    {
        return [
            'id' => $call->id,
            'conversation_id' => $call->conversation_id,
            'caller_id' => $call->caller_id,
            'callee_id' => $call->callee_id,
            'type' => $call->type,
            'status' => $call->status,
            'answered_at' => $call->answered_at?->toIso8601String(),
        ];
    }

    /** Calls whose browser closed without hanging up should not block new calls forever. */
    private function expireStaleCalls(): void
    {
        CallLog::where('status', 'ringing')
            ->where('created_at', '<', now()->subSeconds(self::RING_TIMEOUT_SECONDS + 15))
            ->update(['status' => 'missed', 'ended_at' => now()]);

        CallLog::where('status', 'ongoing')
            ->where('updated_at', '<', now()->subHours(3))
            ->update(['status' => 'ended', 'ended_at' => now()]);
    }
}
