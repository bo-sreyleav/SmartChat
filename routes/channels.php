<?php

use App\Models\Conversation;
use Illuminate\Support\Facades\Broadcast;

// Personal channel: new messages, read receipts, call signaling.
Broadcast::channel('user.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

// Per-conversation channel: used for "typing…" whispers between participants.
Broadcast::channel('conversation.{conversation}', function ($user, Conversation $conversation) {
    return $conversation->hasParticipant($user);
});

// Presence channel: everyone signed in joins it, which powers online/offline dots.
Broadcast::channel('online', function ($user) {
    return ['id' => $user->id, 'name' => $user->name];
});
