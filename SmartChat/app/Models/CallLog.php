<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CallLog extends Model
{
    protected $fillable = ['conversation_id', 'caller_id', 'callee_id', 'type', 'status', 'answered_at', 'ended_at', 'duration'];

    protected function casts(): array
    {
        return ['answered_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function caller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'caller_id');
    }

    public function callee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'callee_id');
    }

    public function involves(User $user): bool
    {
        return in_array($user->id, [$this->caller_id, $this->callee_id], true);
    }

    public function otherUserId(User $user): int
    {
        return $user->id === $this->caller_id ? $this->callee_id : $this->caller_id;
    }

    public function isActive(): bool
    {
        return in_array($this->status, ['ringing', 'ongoing'], true);
    }
}
