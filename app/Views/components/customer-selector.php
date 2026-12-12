<?php
declare(strict_types=1);

use App\Helpers\View;

View::render('components/searchable-selector', compact('id', 'label') + [
    'name' => 'id_pelanggan', 'placeholder' => 'Cari nama atau nomor WhatsApp', 'customerLink' => $customerLink ?? true,
    'marker' => 'customer', 'required' => $required ?? true,
]);
