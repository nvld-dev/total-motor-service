<?php
declare(strict_types=1);

namespace App\Services;

use App\Helpers\AuthStorage;
use RuntimeException;

final class Session
{
    private array $cookie;

    public function __construct(
        private readonly string $directory,
        private readonly int $idleTimeout,
        private readonly int $absoluteLifetime,
        bool $secure,
        private readonly string $environment,
    ) {
        $this->cookie = [
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ];
    }

    public function start(): void
    {
        AuthStorage::prepare($this->directory);
        // Use project-private files and their request lock, independent of other PHP applications.
        session_module_name('files');
        session_save_path($this->directory);
        session_name('TMS2SESSID' . ($this->environment === 'test' ? 'TEST' : ''));
        session_cache_limiter('');
        session_set_cookie_params($this->cookie);
        if (!session_start([
            'use_strict_mode' => 1,
            'use_only_cookies' => 1,
            'use_cookies' => 1,
            'use_trans_sid' => 0,
            'gc_probability' => 1,
            'gc_divisor' => 100,
            'gc_maxlifetime' => $this->absoluteLifetime + 3600,
        ])) {
            throw new RuntimeException('Sesi tidak dapat dimulai.');
        }
    }

    public function get(string $key): mixed
    {
        return $_SESSION[$key] ?? null;
    }

    public function put(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public function pull(string $key): mixed
    {
        $value = $this->get($key);
        unset($_SESSION[$key]);
        return $value;
    }

    public function persistAndClose(): void
    {
        set_error_handler(static function (): never {
            throw new RuntimeException('Sesi tidak dapat disimpan.');
        }, E_WARNING);
        try {
            if (!session_write_close()) {
                throw new RuntimeException('Sesi tidak dapat disimpan.');
            }
        } finally {
            restore_error_handler();
        }
    }

    public function signIn(int $userId): void
    {
        $this->reset();
        $now = time();
        $this->put('account', ['id' => $userId, 'started' => $now, 'lastSeen' => $now]);
    }

    public function userId(): ?int
    {
        $account = $this->get('account');
        if ($account === null) {
            return null;
        }

        $now = time();
        if ($now - $account['lastSeen'] >= $this->idleTimeout
            || $now - $account['started'] >= $this->absoluteLifetime
        ) {
            $this->requireSignIn();
            return null;
        }

        $account['lastSeen'] = $now;
        $this->put('account', $account);
        return $account['id'];
    }

    public function requireSignIn(): void
    {
        $this->reset();
        $this->put('signInRequired', true);
    }

    public function destroy(): void
    {
        $_SESSION = [];
        if (!session_destroy()) {
            throw new RuntimeException('Sesi tidak dapat diakhiri.');
        }

        $options = $this->cookie;
        unset($options['lifetime']);
        setcookie(session_name(), '', $options + ['expires' => 1]);
    }

    private function reset(): void
    {
        $_SESSION = [];
        if (!session_regenerate_id(true)) {
            throw new RuntimeException('ID sesi tidak dapat diperbarui.');
        }
    }
}
