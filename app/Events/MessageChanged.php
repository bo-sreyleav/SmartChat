<?php

namespace App\Events;

use App\Models\Message;
use App\Services\MessagePresenter;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** A message was edited, deleted for everyone, or its reactions changed. */
class MessageChanged implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public Message $message, public string $action) {}

    public function broadcastOn(): array
    {
        return $this->message->conversation->participants
            ->map(fn ($user) => new PrivateChannel('user.'.$user->id))
            ->all();
    }

    public function broadcastAs(): string
    {
        return 'message.changed';
    }

    public function broadcastWith(): array
    {
        return [
            'action' => $this->action,
            'message' => MessagePresenter::message($this->message->fresh()),
        ];
    }
}
