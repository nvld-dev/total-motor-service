<?php
declare(strict_types=1);

use App\Controllers\ShowcaseController;

return [
    '/dev/ui' => [
        'environment' => 'local',
        'handler' => [ShowcaseController::class, 'show'],
    ],
];
