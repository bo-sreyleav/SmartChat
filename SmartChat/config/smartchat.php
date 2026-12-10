<?php

return [
    // Maximum size of one uploaded file, in kilobytes.
    'max_upload_kb' => (int) env('SMARTCHAT_MAX_UPLOAD_KB', 25600),

    // Maximum number of files in one message.
    'max_files_per_message' => 10,

    // Allowed upload extensions (validated on the server).
    'allowed_extensions' => [
        'jpg', 'jpeg', 'png', 'gif', 'webp',
        'mp4', 'webm', 'mov',
        'mp3', 'wav', 'ogg', 'm4a', 'aac', 'weba',
        'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'csv', 'zip',
    ],

    // Messages can be edited / deleted for everyone within this many minutes.
    'edit_window_minutes' => 60 * 24,

    // Emojis offered as one-tap reactions.
    'quick_reactions' => ['👍', '❤️', '😂', '😮', '😢', '🔥'],

    'webrtc' => [
        'stun' => array_values(array_filter(array_map('trim', explode(',', (string) env('WEBRTC_STUN_URLS', 'stun:stun.l.google.com:19302'))))),
        'turn' => [
            'url' => env('WEBRTC_TURN_URL'),
            'username' => env('WEBRTC_TURN_USERNAME'),
            'credential' => env('WEBRTC_TURN_CREDENTIAL'),
        ],
    ],
];
