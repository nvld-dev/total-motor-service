<?php
declare(strict_types=1);

use App\Helpers\View;

View::render('components/page-header', ['title' => 'Dashboard', 'description' => 'Halaman internal administrator.']);
View::render('components/alert', [
    'tone' => 'info',
    'title' => 'Dashboard operasional belum tersedia',
    'message' => 'Ringkasan dan data operasional bengkel akan tersedia pada tahap integrasi dashboard.',
]);
