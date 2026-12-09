<?php
declare(strict_types=1);

use App\Helpers\Environment;

return static function (string $environment): array {
    $readPositiveInt = static function (string $name, int $default, int $maximum): int {
        $value = filter_var(Environment::get($name) ?? $default, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => $maximum],
        ]);
        if ($value === false) {
            throw new RuntimeException("Konfigurasi {$name} tidak valid.");
        }
        return $value;
    };

    $storage = dirname(__DIR__) . '/storage/auth/' . $environment;
    $testRun = $environment === 'test' ? getenv('AUTH_TEST_RUN') : false;
    if ($testRun !== false) {
        if (!preg_match('/\A[a-f0-9]{24}\z/', $testRun)) {
            throw new RuntimeException('Namespace penyimpanan uji tidak valid.');
        }
        $storage .= '/' . $testRun;
    }

    return [
        'storage' => $storage,
        'idleTimeout' => $readPositiveInt('AUTH_IDLE_TIMEOUT', 1800, 604800),
        'absoluteLifetime' => $readPositiveInt('AUTH_ABSOLUTE_LIFETIME', 43200, 604800),
        'loginLimit' => $readPositiveInt('AUTH_RATE_LIMIT', 5, 1000),
        'sourceLimit' => $readPositiveInt('AUTH_RATE_SOURCE_LIMIT', 30, 1000),
        'loginWindow' => $readPositiveInt('AUTH_RATE_WINDOW', 900, 86400),
    ];
};
