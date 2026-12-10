<?php

namespace App\Policies;

use App\Models\MessageAttachment;
use App\Models\User;

class MessageAttachmentPolicy
{
    /** Files are private: only conversation participants can open them. */
    public function view(User $user, MessageAttachment $attachment): bool
    {
        $message = $attachment->message;

        return $message
            && ! $message->isDeletedForEveryone()
            && $message->conversation->hasParticipant($user);
    }
}
