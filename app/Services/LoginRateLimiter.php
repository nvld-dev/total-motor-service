<?php
declare(strict_types=1);

namespace App\Services;

use App\Helpers\AuthStorage;
use Closure;
use RuntimeException;

final class LoginRateLimiter
{
    public function __construct(
        private readonly string $directory,
        private readonly int $limit,
        private readonly int $sourceLimit,
        private readonly int $window,
    ) {
    }

    public function authenticate(string $username, string $address, Closure $verify): ?int
    {
        $ip = @inet_pton($address);
        $source = hash('sha256', $ip === false ? 'unknown' : $ip);
        $identity = hash('sha256', $source . ':' . strtolower($username));
        $sourceKey = 'source:' . $source;
        $identityKey = 'identity:' . $identity;

        AuthStorage::prepare($this->directory);
        // A fixed set of 16 locks bounds the number of files, independent of traffic.
        $path = $this->directory . '/' . $source[0];
        $lock = fopen($path . '.lock', 'c');
        if ($lock === false) {
            throw new RuntimeException('Penyimpanan pembatas masuk tidak tersedia.');
        }

        try {
            if (!flock($lock, LOCK_EX)) {
                throw new RuntimeException('Penyimpanan pembatas masuk tidak dapat dikunci.');
            }
            $now = time();
            $original = $this->read($path . '.json');
            $entries = array_filter($original, static fn (array $entry): bool => $entry['until'] > $now);
            $retryAfter = $this->retryAfter($entries, $identityKey, $sourceKey, $now);
            $userId = null;

            if ($retryAfter === 0) {
                $userId = $verify();
                if ($userId === null) {
                    foreach ([$identityKey, $sourceKey] as $key) {
                        $entries[$key] ??= ['count' => 0, 'until' => $now + $this->window];
                        $entries[$key]['count']++;
                    }
                    $retryAfter = $this->retryAfter($entries, $identityKey, $sourceKey, $now);
                } else {
                    unset($entries[$identityKey]);
                }
            }

            if ($entries !== $original) {
                $this->write($path . '.json', $entries);
            }
            if ($retryAfter > 0) {
                throw new LoginRateLimited($retryAfter);
            }
            return $userId;
        } finally {
            fclose($lock);
        }
    }

    private function retryAfter(array $entries, string $identity, string $source, int $now): int
    {
        $identityUntil = ($entries[$identity]['count'] ?? 0) >= $this->limit ? $entries[$identity]['until'] : $now;
        $sourceUntil = ($entries[$source]['count'] ?? 0) >= $this->sourceLimit ? $entries[$source]['until'] : $now;
        return max($identityUntil, $sourceUntil) - $now;
    }

    private function read(string $path): array
    {
        if (!is_file($path)) {
            return [];
        }
        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new RuntimeException('Pembatas masuk tidak dapat dibaca.');
        }
        return json_decode($contents, true, flags: JSON_THROW_ON_ERROR);
    }

    private function write(string $path, array $entries): void
    {
        $temporary = $path . '.new';
        $contents = json_encode($entries, JSON_THROW_ON_ERROR);
        if (file_put_contents($temporary, $contents) !== strlen($contents) || !rename($temporary, $path)) {
            throw new RuntimeException('Pembatas masuk tidak dapat disimpan.');
        }
    }
}
