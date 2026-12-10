<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Conversation extends Model
{
    protected $fillable = ['type', 'direct_key', 'last_message_at'];

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime'];
    }

    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'conversation_participants')
            ->withTimestamps();
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function latestMessage(): HasOne
    {
        return $this->hasOne(Message::class)->latestOfMany();
    }

    public function callLogs(): HasMany
    {
        return $this->hasMany(CallLog::class);
    }

    public function hasParticipant(User|int $user): bool
    {
        $id = $user instanceof User ? $user->id : $user;

        return $this->participants()->whereKey($id)->exists();
    }

    /** The other person in a one-to-one conversation. */
    public function otherParticipant(User $user): ?User
    {
        $participants = $this->relationLoaded('participants') ? $this->participants : $this->participants()->get();

        return $participants->firstWhere('id', '!=', $user->id);
    }

    public function scopeForUser(Builder $query, User $user): Builder
    {
        return $query->whereHas('participants', fn ($q) => $q->whereKey($user->id));
    }

    public static function directKey(int $a, int $b): string
    {
        return min($a, $b).':'.max($a, $b);
    }

    /** Find (or create) the one-to-one conversation between two users. */
    public static function between(User $a, User $b): self
    {
        $conversation = static::firstOrCreate(
            ['direct_key' => static::directKey($a->id, $b->id)],
            ['type' => 'direct']
        );

        if ($conversation->wasRecentlyCreated) {
            $conversation->participants()->attach([
                $a->id => ['joined_at' => now()],
                $b->id => ['joined_at' => now()],
            ]);
        }

        return $conversation;
    }

    /** Messages this user has not read yet (sent by someone else). */
    public function unreadCountFor(User $user): int
    {
        return $this->messages()
            ->where('user_id', '!=', $user->id)
            ->whereNull('deleted_for_everyone_at')
            ->whereDoesntHave('reads', fn ($q) => $q->where('user_id', $user->id))
            ->whereDoesntHave('hiddenFor', fn ($q) => $q->where('user_id', $user->id))
            ->count();
    }
}
