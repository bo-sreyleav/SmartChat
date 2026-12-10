<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Message extends Model
{
    protected $fillable = ['conversation_id', 'user_id', 'type', 'body', 'reply_to_id', 'is_forwarded', 'edited_at', 'deleted_for_everyone_at'];

    protected function casts(): array
    {
        return [
            'is_forwarded' => 'boolean',
            'edited_at' => 'datetime',
            'deleted_for_everyone_at' => 'datetime',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'reply_to_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(MessageAttachment::class);
    }

    public function reactions(): HasMany
    {
        return $this->hasMany(MessageReaction::class);
    }

    public function reads(): HasMany
    {
        return $this->hasMany(MessageRead::class);
    }

    public function hiddenFor(): HasMany
    {
        return $this->hasMany(MessageHidden::class);
    }

    public function isDeletedForEveryone(): bool
    {
        return $this->deleted_for_everyone_at !== null;
    }

    /** Messages a user is allowed to see (not hidden with "delete for me"). */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->whereDoesntHave('hiddenFor', fn ($q) => $q->where('user_id', $user->id));
    }

    public function scopeWithChatRelations(Builder $query): Builder
    {
        return $query->with(['sender', 'attachments', 'reactions', 'reads', 'replyTo.sender', 'replyTo.attachments']);
    }
}
