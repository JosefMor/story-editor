<?php

declare(strict_types=1);

return [
    'excluded_domains' => [
        // Images on these domains remain linked remotely.
        'localhost',
        '127.0.0.1',
        'example.com',
    ],
    'max_file_bytes' => 5 * 1024 * 1024,
    'max_images' => 20,
    'timeout_seconds' => 10,
];
