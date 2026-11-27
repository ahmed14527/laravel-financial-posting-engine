<?php

return [
    'paths' => [
        realpath(base_path('../frontend/views')) ?: base_path('../frontend/views'),
        resource_path('views'),
    ],

    'compiled' => env(
        'VIEW_COMPILED_PATH',
        realpath(storage_path('framework/views'))
    ),
];
