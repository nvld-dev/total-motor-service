<?php
declare(strict_types=1);

namespace App\Helpers;

use App\Models\LicensePlate;
use InvalidArgumentException;

final class View
{
    public static function render(string $template, array $data = []): void
    {
        if (!preg_match('~\A(?:layouts|partials|components|pages)/[a-z][a-z0-9-]*\z~', $template)) {
            throw new InvalidArgumentException('Nama template tidak valid.');
        }

        extract($data, EXTR_SKIP);
        require dirname(__DIR__) . '/Views/' . $template . '.php';
    }

    public static function e(string|int $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function plate(?string $value): string
    {
        $formatted = LicensePlate::format($value ?? '');
        return $formatted === '' ? '—' : $formatted;
    }

    public static function capture(string $template, array $data): string
    {
        ob_start();
        try {
            self::render($template, $data);
            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    public static function icon(string $name, int $size = 20): void
    {
        $fragment = self::e($name);
        echo '<svg class="icon" aria-hidden="true" focusable="false" width="', $size, '" height="', $size,
            '"><use href="/assets/icons/lucide.svg#', $fragment, '"></use></svg>';
    }
}
