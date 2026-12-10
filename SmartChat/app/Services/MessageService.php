<?php

namespace App\Services;

use App\Events\MessageSent;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageAttachment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Creates messages (with files) in one place, so sending, forwarding
 * and call history all behave the same way.
 */
class MessageService
{
    /**
     * @param  array<UploadedFile>  $files
     */
    public function send(
        Conversation $conversation,
        User $sender,
        ?string $body,
        array $files = [],
        ?int $replyToId = null,
        ?UploadedFile $voice = null,
        ?int $voiceDuration = null,
    ): Message {
        $stored = []; // keep track so we can clean up if something fails

        try {
            $message = DB::transaction(function () use ($conversation, $sender, $body, $files, $replyToId, $voice, $voiceDuration, &$stored) {
                $type = $voice ? 'voice' : (count($files) ? 'media' : 'text');

                $message = $conversation->messages()->create([
                    'user_id' => $sender->id,
                    'type' => $type,
                    'body' => filled($body) ? trim($body) : null,
                    'reply_to_id' => $replyToId,
                ]);

                if ($voice) {
                    $stored[] = $this->storeFile($message, $voice, true, $voiceDuration);
                }

                foreach ($files as $file) {
                    $stored[] = $this->storeFile($message, $file);
                }

                $conversation->forceFill(['last_message_at' => $message->created_at])->save();

                return $message;
            });
        } catch (\Throwable $e) {
            foreach ($stored as $path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }

        $this->broadcastNew($message);

        return $message;
    }

    /** A system-style message that records a call in the chat history. */
    public function callRecord(Conversation $conversation, User $caller, string $text): Message
    {
        $message = $conversation->messages()->create([
            'user_id' => $caller->id,
            'type' => 'call',
            'body' => $text,
        ]);
        $conversation->forceFill(['last_message_at' => $message->created_at])->save();
        $this->broadcastNew($message);

        return $message;
    }

    public function forward(Message $original, Conversation $target, User $sender): Message
    {
        $original->loadMissing('attachments');

        $message = DB::transaction(function () use ($original, $target, $sender) {
            $message = $target->messages()->create([
                'user_id' => $sender->id,
                'type' => $original->type,
                'body' => $original->body,
                'is_forwarded' => true,
            ]);

            foreach ($original->attachments as $attachment) {
                // Copy the file so deleting the original never breaks the forwarded one.
                $newPath = 'attachments/'.$target->id.'/'.Str::uuid().'.'.pathinfo($attachment->path, PATHINFO_EXTENSION);
                Storage::disk($attachment->disk)->copy($attachment->path, $newPath);

                $message->attachments()->create([
                    'kind' => $attachment->kind,
                    'disk' => $attachment->disk,
                    'path' => $newPath,
                    'original_name' => $attachment->original_name,
                    'mime_type' => $attachment->mime_type,
                    'size' => $attachment->size,
                    'duration' => $attachment->duration,
                ]);
            }

            $target->forceFill(['last_message_at' => $message->created_at])->save();

            return $message;
        });

        $this->broadcastNew($message);

        return $message;
    }

    private function storeFile(Message $message, UploadedFile $file, bool $isVoice = false, ?int $duration = null): string
    {
        // Detect the real type from the file contents, not the browser's claim.
        $mime = $file->getMimeType() ?: 'application/octet-stream';

        if ($isVoice) {
            // Recorders produce webm/ogg/mp4 containers; label them as audio so <audio> plays them.
            $mime = match (true) {
                str_contains($mime, 'webm') => 'audio/webm',
                str_contains($mime, 'ogg') => 'audio/ogg',
                str_contains($mime, 'mp4'), str_contains($mime, 'm4a') => 'audio/mp4',
                default => $mime,
            };
        }

        $extension = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'bin');
        $path = $file->storeAs(
            'attachments/'.$message->conversation_id,
            Str::uuid().'.'.$extension,
            'local' // private disk: storage/app/private, never directly reachable from the web
        );

        $message->attachments()->create([
            'kind' => MessageAttachment::kindFor($mime, $isVoice),
            'disk' => 'local',
            'path' => $path,
            'original_name' => $isVoice ? 'Voice message.'.$extension : Str::limit($file->getClientOriginalName(), 200, ''),
            'mime_type' => $mime,
            'size' => $file->getSize(),
            'duration' => $duration,
        ]);

        return $path;
    }

    private function broadcastNew(Message $message): void
    {
        $message->load('conversation.participants');
        rescue(fn () => broadcast(new MessageSent($message)), report: true);
    }
}
