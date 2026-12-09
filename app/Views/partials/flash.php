<?php
declare(strict_types=1);

use App\Helpers\View;

foreach ($messages as $message) {
    View::render('components/alert', $message);
}
