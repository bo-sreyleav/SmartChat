<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\MessageAttachment;
use App\Models\User;
use App\Services\MessagePresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ChatController extends Controller
{
    /** The main chat screen (no conversation open). */
    public function index(Request $request): View
    {
        return $this->chatView($request->user(), null);
    }

    /** The main chat screen with one conversation open. */
    public function show(Request $request, Conversation $conversation): View
    {
        $this->authorize('view', $conversation);

        return $this->chatView($request->user(), $conversation);
    }

    private function chatView(User $user, ?Conversation $conversation): View
    {
        return view('chat.index', [
            'activeConversationId' => $conversation?->id,
            'clientConfig' => [
                'user' => $user->toPublicArray(),
                'preferences' => $user->allPreferences(),
                'activeConversationId' => $conversation?->id,
                'quickReactions' => config('smartchat.quick_reactions'),
                'maxUploadKb' => config('smartchat.max_upload_kb'),
                'maxFiles' => config('smartchat.max_files_per_message'),
                'allowedExtensions' => config('smartchat.allowed_extensions'),
                'iceServers' => $this->iceServers(),
                'emojiDataUrl' => asset('vendor/emoji/data.json'),
                'routes' => [
                    'chat' => route('dashboard'),
                ],
            ],
        ]);
    }

    /** Sidebar list (AJAX). */
    public function conversations(Request $request): JsonResponse
    {
        $user = $request->user();

        $conversations = Conversation::forUser($user)
            ->with(['participants', 'latestMessage.attachments'])
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn ($c) => MessagePresenter::conversation($c, $user));

        return response()->json(['conversations' => $conversations]);
    }

    /** Start (or reopen) a one-to-one chat with another user. */
    public function start(Request $request): JsonResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        abort_if((int) $data['user_id'] === $request->user()->id, 422, 'You cannot start a chat with yourself.');

        $conversation = Conversation::between($request->user(), User::findOrFail($data['user_id']));
        $conversation->load(['participants', 'latestMessage.attachments']);

        return response()->json([
            'conversation' => MessagePresenter::conversation($conversation, $request->user()),
        ]);
    }

    /** Header + right panel data for one conversation. */
    public function details(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorize('view', $conversation);
        $conversation->load(['participants', 'latestMessage.attachments']);

        return response()->json([
            'conversation' => MessagePresenter::conversation($conversation, $request->user()),
        ]);
    }

    /** Shared media, files and links for the right panel. */
    public function shared(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorize('view', $conversation);
        $user = $request->user();

        $attachments = MessageAttachment::query()
            ->whereHas('message', fn ($q) => $q
                ->where('conversation_id', $conversation->id)
                ->whereNull('deleted_for_everyone_at')
                ->visibleTo($user))
            ->latest('id')
            ->limit(120)
            ->get();

        $links = $conversation->messages()
            ->visibleTo($user)
            ->whereNull('deleted_for_everyone_at')
            ->where('body', 'like', '%http%')
            ->latest('id')
            ->limit(100)
            ->get(['id', 'body', 'created_at'])
            ->flatMap(function ($m) {
                preg_match_all('~https?://[^\s<>"\']+~i', (string) $m->body, $found);

                return collect($found[0])->map(fn ($url) => [
                    'url' => rtrim($url, '.,);!?'),
                    'message_id' => $m->id,
                    'created_at' => $m->created_at->toIso8601String(),
                ]);
            })
            ->unique('url')
            ->take(50)
            ->values();

        return response()->json([
            'media' => $attachments->whereIn('kind', ['image', 'video'])->map(fn ($a) => MessagePresenter::attachment($a))->values(),
            'files' => $attachments->whereIn('kind', ['file', 'audio', 'voice'])->map(fn ($a) => MessagePresenter::attachment($a))->values(),
            'links' => $links,
        ]);
    }

    private function iceServers(): array
    {
        $servers = [];
        $stun = config('smartchat.webrtc.stun');
        if ($stun) {
            $servers[] = ['urls' => $stun];
        }
        $turn = config('smartchat.webrtc.turn');
        if (! empty($turn['url'])) {
            $servers[] = [
                'urls' => array_map('trim', explode(',', $turn['url'])),
                'username' => $turn['username'],
                'credential' => $turn['credential'],
            ];
        }

        return $servers;
    }
}
