<?php
declare(strict_types=1);

use App\Helpers\Environment;

return static function (string $environment): array {
    $prefix = $environment === 'test' ? 'DB_TEST_' : 'DB_';
    $schema = Environment::get($prefix . 'NAME');
    $host = Environment::get($prefix . 'HOST') ?? '127.0.0.1';
    $port = filter_var(Environment::get($prefix . 'PORT') ?? '3306', FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => 65535],
    ]);
    $user = Environment::get($prefix . 'USER');
    $password = Environment::get($prefix . 'PASSWORD');

    if ($schema === null || !preg_match('/\A[a-zA-Z0-9_]{1,64}\z/', $schema)
        || !preg_match('/\A[a-zA-Z0-9.:-]+\z/', $host)
        || $port === false || $user === null || $user === '' || $password === null
    ) {
        throw new RuntimeException('Konfigurasi database belum lengkap atau tidak valid.');
    }
    if ($environment === 'test' && $schema !== 'total_motor_service_2_test') {
        throw new RuntimeException('Lingkungan test memerlukan skema total_motor_service_2_test.');
    }
    if ($environment !== 'test' && strcasecmp($schema, 'total_motor_service_2_test') === 0) {
        throw new RuntimeException('Skema total_motor_service_2_test khusus untuk lingkungan test.');
    }

    return ['host' => $host, 'port' => $port, 'schema' => $schema, 'user' => $user, 'password' => $password];
};
