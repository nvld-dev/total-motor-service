<?php
declare(strict_types=1);

use App\Helpers\View;

if (isset($column['template'])) {
    View::render($column['template'], ['value' => $value]);
} elseif (!empty($column['truncate'])) {
    echo '<span class="record-text" title="', View::e($value), '">', View::e($value), '</span>';
} elseif (!empty($column['badge'])) {
    View::render('components/badge', ['status' => $value]);
} elseif (!empty($column['strong'])) {
    echo '<strong>', View::e($value), '</strong>';
} else {
    echo View::e($value);
}
