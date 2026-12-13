<?php
declare(strict_types=1);

use App\Helpers\View;

View::render('components/dropdown', [
    'label' => 'Aksi',
    'icon' => 'ellipsis',
    'iconOnly' => true,
    'items' => [[
        'text' => 'Edit', 'icon' => 'pencil', 'dialog' => 'expense-dialog', 'controls' => ['expense-form' => $value],
    ]],
]);
