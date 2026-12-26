<?php

declare(strict_types=1);

return [
    'csp_safe' => true,
    'inject_assets' => false,
    'make_command' => [
        'type' => 'class',
        'emoji' => false,
        'with' => ['js' => false, 'css' => false, 'test' => false],
    ],
    'navigate' => [
        'show_progress_bar' => false,
        'progress_bar_color' => '#000000',
    ],
];
