<?php
declare(strict_types=1);

use App\Helpers\View;

if (!empty($column['badge'])) {
    View::render('components/badge', ['status' => $value]);
} elseif (!empty($column['strong'])) {
    echo '<strong>', View::e($value), '</strong>';
} else {
    echo View::e($value);
}
