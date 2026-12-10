<?php

namespace App\Http\Controllers;

use App\Models\MessageAttachment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AttachmentController extends Controller
{
    /**
     * Streams a private file after checking the viewer is in the conversation.
     * Range requests are supported, so audio/video can seek.
     */
    public function show(Request $request, MessageAttachment $attachment): BinaryFileResponse
    {
        $this->authorize('view', $attachment);

        $disk = Storage::disk($attachment->disk);
        abort_unless($disk->exists($attachment->path), 404);

        $inlineSafe = in_array($attachment->kind, ['image', 'video', 'audio', 'voice'], true)
            && $attachment->mime_type !== 'image/svg+xml';
        $disposition = ($request->boolean('download') || ! $inlineSafe) ? 'attachment' : 'inline';

        $response = response()->file($disk->path($attachment->path), [
            'Content-Type' => $attachment->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=86400',
        ]);
        $safeName = str_replace(['/', chr(92), '%'], '-', $attachment->original_name);
        $response->setContentDisposition($disposition, $safeName, 'file');

        return $response;
    }
}
