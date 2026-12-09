<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\View;

final class ShowcaseController
{
    public static function show(array $config): void
    {
        $navigation = require dirname(__DIR__, 2) . '/config/navigation.php';
        $pageData = require dirname(__DIR__) . '/Views/pages/showcase-data.php';

        View::render('layouts/base', [
            'title' => 'UI Component Showcase',
            'compactTitle' => 'Komponen UI',
            'appName' => $config['name'],
            'navigation' => $navigation,
            'active' => 'dashboard',
            'navigationUrls' => ['dashboard' => '/dev/ui'],
            'page' => 'pages/showcase',
            'pageData' => $pageData,
            'accountName' => 'Administrator Demo',
            'notifications' => [
                ['icon' => 'package', 'text' => 'Stok filter oli menipis · contoh'],
                ['icon' => 'calendar-clock', 'text' => 'Satu jadwal servis jatuh tempo · contoh'],
            ],
        ]);
    }
}
