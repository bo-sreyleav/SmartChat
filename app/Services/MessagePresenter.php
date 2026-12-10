<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageAttachment;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Turns models into the JSON shape the JavaScript client understands.
 * The output does not depend on who is viewing it, so the exact same
 * payload can be returned by AJAX and sent through broadcasting.
 */
class MessagePresenter
{
    public static function message(Message $message): array
    {
        $message->loadMissing(['sender', 'attachments', 'reactions', 'reads', 'replyTo.sender', 'replyTo.attachments']);
        $deleted = $message->isDeletedForEveryone();

        return [
            'id' => $message->id,
            'conversation_id' => $message->conversation_id,
            'user_id' => $message->user_id,
            'sender' => [
                'id' => $message->sender?->id,
                'name' => $message->sender?->name ?? 'Deleted user',
                'initials' => $message->sender?->initials ?? '?',
                'avatar_url' => $message->sender?->avatar_url,
            ],
            'type' => $message->type,
            'body' => $deleted ? null : $message->body,
            'is_forwarded' => $message->is_forwarded,
            'is_edited' => $message->edited_at !== null,
            'is_deleted' => $deleted,
            'reply_to' => (! $deleted && $message->replyTo) ? [
                'id' => $message->replyTo->id,
                'sender_name' => $message->replyTo->sender?->name ?? 'Deleted user',
                'preview' => static::preview($message->replyTo),
            ] : null,
            'attachments' => $deleted ? [] : $message->attachments->map(fn ($a) => static::attachment($a))->values(),
            'reactions' => $deleted ? [] : $message->reactions
                ->groupBy('emoji')
                ->map(fn ($group, $emoji) => [
                    'emoji' => $emoji,
                    'count' => $group->count(),
                    'user_ids' => $group->pluck('user_id')->values(),
                ])->values(),
            'read_by' => $message->reads->pluck('user_id')->values(),
            'created_at' => $message->created_at?->toIso8601String(),
            'updated_at' => $message->updated_at?->toIso8601String(),
        ];
    }

    public static function attachment(MessageAttachment $a): array
    {
        return [
            'id' => $a->id,
            'kind' => $a->kind,
            'name' => $a->original_name,
            'mime_type' => $a->mime_type,
            'size' => $a->size,
            'duration' => $a->duration,
            'url' => route('attachments.show', $a),
            'download_url' => route('attachments.show', [$a, 'download' => 1]),
        ];
    }

    /** One-line text used in the sidebar and reply previews. */
    public static function preview(?Message $message): string
    {
        if (! $message) {
            return '';
        }
        if ($message->isDeletedForEveryone()) {
            return 'Message deleted';
        }
        if ($message->type === 'call') {
            return $message->body ?? 'Call';
        }
        if (filled($message->body)) {
            return Str::limit($message->body, 80);
        }

        $first = $message->attachments->first();

        return match ($first?->kind) {
            'voice' => '🎤 Voice message',
            'image' => '🖼 Photo',
            'video' => '🎬 Video',
            'audio' => '🎵 Audio',
            'file' => '📄 '.$first->original_name,
            default => '',
        };
    }

    public static function conversation(Conversation $conversation, User $viewer): array
    {
        $other = $conversation->otherParticipant($viewer);
        $latest = $conversation->latestMessage;
        $latestVisible = $latest && ! $latest->hiddenFor()->where('user_id', $viewer->id)->exists();

        return [
            'id' => $conversation->id,
            'user' => $other?->toPublicArray(),
            'is_recently_active' => $other?->last_seen_at?->gt(now()->subMinutes(2)) ?? false,
            'last_message' => $latest && $latestVisible ? [
                'id' => $latest->id,
                'user_id' => $latest->user_id,
                'preview' => static::preview($latest),
                'created_at' => $latest->created_at?->toIso8601String(),
            ] : null,
            'unread_count' => $conversation->unreadCountFor($viewer),
            'last_message_at' => ($conversation->last_message_at ?? $conversation->created_at)?->toIso8601String(),
            'url' => route('chat.show', $conversation),
        ];
    }
}
