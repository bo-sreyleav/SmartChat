<?php

namespace App\Http\Controllers;

use App\Events\MessageChanged;
use App\Events\MessagesRead;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageHidden;
use App\Models\MessageRead;
use App\Services\MessagePresenter;
use App\Services\MessageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class MessageController extends Controller
{
    public function __construct(private MessageService $messages) {}

    /**
     * Load history. ?before_id=X loads older messages (infinite scroll).
     */
    public function index(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorize('view', $conversation);
        $request->validate(['before_id' => ['nullable', 'integer']]);

        $page = $conversation->messages()
            ->visibleTo($request->user())
            ->withChatRelations()
            ->when($request->before_id, fn ($q, $id) => $q->where('id', '<', $id))
            ->orderByDesc('id')
            ->limit(41)
            ->get();

        $hasMore = $page->count() > 40;

        return response()->json([
            'messages' => $page->take(40)->reverse()->values()->map(fn ($m) => MessagePresenter::message($m)),
            'has_more' => $hasMore,
            'server_time' => now()->toIso8601String(),
        ]);
    }

    /**
     * AJAX polling: everything new or changed since a moment in time.
     * This keeps the chat live even if the WebSocket server is not running.
     */
    public function sync(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorize('view', $conversation);
        $data = $request->validate(['since' => ['required', 'date']]);

        // Small overlap so nothing is missed at second boundaries; the client de-duplicates.
        $since = Carbon::parse($data['since'])->subSeconds(2);

        $changed = $conversation->messages()
            ->visibleTo($request->user())
            ->withChatRelations()
            ->where('updated_at', '>=', $since)
            ->orderBy('id')
            ->limit(200)
            ->get();

        return response()->json([
            'messages' => $changed->map(fn ($m) => MessagePresenter::message($m)),
            'server_time' => now()->toIso8601String(),
        ]);
    }

    public function store(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorize('sendMessage', $conversation);
        $maxKb = config('smartchat.max_upload_kb');

        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:5000'],
            'reply_to_id' => ['nullable', 'integer', Rule::exists('messages', 'id')->where('conversation_id', $conversation->id)],
            'files' => ['nullable', 'array', 'max:'.config('smartchat.max_files_per_message')],
            'files.*' => ['file', 'max:'.$maxKb, 'extensions:'.implode(',', config('smartchat.allowed_extensions'))],
            'voice' => ['nullable', 'file', 'max:'.$maxKb, 'mimetypes:audio/*,video/webm,video/mp4,video/ogg,application/ogg'],
            'voice_duration' => ['nullable', 'integer', 'min:0', 'max:3600'],
        ], [
            'files.*.extensions' => 'This file type is not allowed.',
            'files.*.max' => 'Each file must be smaller than '.round($maxKb / 1024).' MB.',
            'voice.mimetypes' => 'The recording format was not recognised as audio.',
        ]);

        $files = $request->file('files', []);
        if (blank($data['body'] ?? null) && ! $files && ! $request->hasFile('voice')) {
            return response()->json(['message' => 'Type a message or attach a file.'], 422);
        }

        $message = $this->messages->send(
            $conversation,
            $request->user(),
            $data['body'] ?? null,
            $files,
            $data['reply_to_id'] ?? null,
            $request->file('voice'),
            isset($data['voice_duration']) ? (int) $data['voice_duration'] : null,
        );

        return response()->json(['message' => MessagePresenter::message($message->fresh())], 201);
    }

    public function update(Request $request, Message $message): JsonResponse
    {
        $this->authorize('update', $message);
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);

        $message->update(['body' => trim($data['body']), 'edited_at' => now()]);
        $this->broadcastChange($message, 'edited');

        return response()->json(['message' => MessagePresenter::message($message->fresh())]);
    }

    /** ?scope=me hides it for you; ?scope=everyone removes it for both people. */
    public function destroy(Request $request, Message $message): JsonResponse
    {
        $this->authorize('view', $message);
        $scope = $request->validate(['scope' => ['required', 'in:me,everyone']])['scope'];

        if ($scope === 'me') {
            MessageHidden::firstOrCreate(['message_id' => $message->id, 'user_id' => $request->user()->id]);

            return response()->json(['hidden' => true, 'id' => $message->id]);
        }

        $this->authorize('deleteForEveryone', $message);

        DB::transaction(function () use ($message) {
            $message->attachments->each->delete(); // also deletes the stored files
            $message->reactions()->delete();
            $message->update(['body' => null, 'deleted_for_everyone_at' => now()]);
        });

        $this->broadcastChange($message, 'deleted');

        return response()->json(['message' => MessagePresenter::message($message->fresh())]);
    }

    /**
     * Add, change or remove your reaction. Sending the emoji you already
     * used removes it; sending a different one replaces it.
     */
    public function react(Request $request, Message $message): JsonResponse
    {
        $this->authorize('view', $message);
        abort_if($message->isDeletedForEveryone() || $message->type === 'call', 422, 'This message cannot be reacted to.');

        $data = $request->validate([
            'emoji' => ['required', 'string', 'max:32', 'regex:/^(?=.*[\p{Extended_Pictographic}\x{1F1E6}-\x{1F1FF}])[\p{Extended_Pictographic}\p{Emoji_Component}\x{200D}\x{FE0F}\x{20E3}]+$/u'],
        ]);

        $existing = $message->reactions()->where('user_id', $request->user()->id)->first();

        if ($existing && $existing->emoji === $data['emoji']) {
            $existing->delete();
        } elseif ($existing) {
            $existing->update(['emoji' => $data['emoji']]);
        } else {
            $message->reactions()->create(['user_id' => $request->user()->id, 'emoji' => $data['emoji']]);
        }

        $message->touch(); // so AJAX polling picks up the change
        $this->broadcastChange($message, 'reacted');

        return response()->json(['message' => MessagePresenter::message($message->fresh())]);
    }

    public function forward(Request $request, Message $message): JsonResponse
    {
        $this->authorize('view', $message);
        abort_if($message->isDeletedForEveryone() || $message->type === 'call', 422, 'This message cannot be forwarded.');

        $data = $request->validate([
            'conversation_ids' => ['required', 'array', 'min:1', 'max:10'],
            'conversation_ids.*' => ['integer', 'distinct'],
        ]);

        $targets = Conversation::forUser($request->user())->whereIn('id', $data['conversation_ids'])->get();
        abort_if($targets->isEmpty(), 422, 'Choose at least one of your chats.');

        foreach ($targets as $target) {
            $this->messages->forward($message, $target, $request->user());
        }

        return response()->json(['forwarded_to' => $targets->pluck('id')]);
    }

    /** Mark everything the other person sent as read, and tell them. */
    public function markRead(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorize('view', $conversation);
        $user = $request->user();

        $unread = $conversation->messages()
            ->where('user_id', '!=', $user->id)
            ->whereDoesntHave('reads', fn ($q) => $q->where('user_id', $user->id))
            ->get(['id', 'user_id']);

        if ($unread->isNotEmpty()) {
            $now = now();
            MessageRead::insertOrIgnore($unread->map(fn ($m) => [
                'message_id' => $m->id, 'user_id' => $user->id, 'read_at' => $now,
            ])->all());
            Message::whereIn('id', $unread->pluck('id'))->update(['updated_at' => $now]);

            rescue(fn () => broadcast(new MessagesRead(
                $conversation->id,
                $user->id,
                $unread->pluck('id')->all(),
                $unread->pluck('user_id')->unique()->values()->all(),
            )), report: true);
        }

        return response()->json(['read' => $unread->count()]);
    }

    public function search(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorize('view', $conversation);
        $q = $request->validate(['q' => ['required', 'string', 'min:2', 'max:100']])['q'];
        $escaped = addcslashes($q, '%_\\');

        $results = $conversation->messages()
            ->visibleTo($request->user())
            ->whereNull('deleted_for_everyone_at')
            ->where('type', '!=', 'call')
            ->where('body', 'like', "%{$escaped}%")
            ->withChatRelations()
            ->latest('id')
            ->limit(50)
            ->get();

        return response()->json(['results' => $results->map(fn ($m) => MessagePresenter::message($m))]);
    }

    private function broadcastChange(Message $message, string $action): void
    {
        $message->load('conversation.participants');
        rescue(fn () => broadcast(new MessageChanged($message, $action)), report: true);
    }
}
