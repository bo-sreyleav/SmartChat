<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Carries call events (invite / accepted / rejected / ended) and
 * WebRTC signaling data (offer / answer / ICE candidate) to one user.
 */
class CallSignal implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public int $toUserId, public array $payload) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('user.'.$this->toUserId);
    }

    public function broadcastAs(): string
    {
        return 'call.signal';
    }

    public function broadcastWith(): array
    {
        return $this->payload;
    }
}
