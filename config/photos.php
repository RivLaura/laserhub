<?php

return [
    'disk' => 'experience_photos',

    'allowed_mime_types' => [
        'image/jpeg',
        'image/png',
        'image/webp',
    ],

    'allowed_extensions' => [
        'jpg',
        'jpeg',
        'png',
        'webp',
    ],

    'max_size_kb' => 5120,
];
