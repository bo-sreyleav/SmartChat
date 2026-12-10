<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class MessageAttachment extends Model
{
    protected $fillable = ['message_id', 'kind', 'disk', 'path', 'original_name', 'mime_type', 'size', 'duration'];

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    protected static function booted(): void
    {
        // Remove the stored file when the database row is deleted.
        static::deleting(function (MessageAttachment $attachment) {
            Storage::disk($attachment->disk)->delete($attachment->path);
        });
    }

    public static function kindFor(string $mime, bool $isVoice = false): string
    {
        if ($isVoice) {
            return 'voice';
        }

        return match (true) {
            str_starts_with($mime, 'image/') => 'image',
            str_starts_with($mime, 'video/') => 'video',
            str_starts_with($mime, 'audio/') => 'audio',
            default => 'file',
        };
    }
}
