<?php

namespace App\Policies;

use App\Models\Message;
use App\Models\User;

class MessagePolicy
{
    /** Anyone in the conversation can see, react to, forward or hide a message. */
    public function view(User $user, Message $message): bool
    {
        return $message->conversation->hasParticipant($user);
    }

    /** Only the sender can edit, only text, only within the edit window. */
    public function update(User $user, Message $message): bool
    {
        return $message->user_id === $user->id
            && ! $message->isDeletedForEveryone()
            && in_array($message->type, ['text', 'media'], true)
            && $message->created_at->gt(now()->subMinutes(config('smartchat.edit_window_minutes')));
    }

    /** Only the sender can delete for everyone, within the edit window. */
    public function deleteForEveryone(User $user, Message $message): bool
    {
        return $message->user_id === $user->id
            && ! $message->isDeletedForEveryone()
            && $message->type !== 'call'
            && $message->created_at->gt(now()->subMinutes(config('smartchat.edit_window_minutes')));
    }
}
