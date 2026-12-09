<?php
declare(strict_types=1);

namespace App\Helpers;

use ErrorException;
use Throwable;

final class ErrorHandler
{
    public static function register(string $logFile): void
    {
        error_reporting(E_ALL);
        ini_set('log_errors', '0');

        set_error_handler(static function (int $severity, string $_message, string $file, int $line) use ($logFile): bool {
            if (!(error_reporting() & $severity)) {
                return false;
            }

            if ($severity === E_USER_ERROR || $severity === E_RECOVERABLE_ERROR) {
                throw new ErrorException('Terjadi kesalahan PHP.', 0, $severity, $file, $line);
            }

            self::log($logFile, "PHP error {$severity}", $file, $line);
            return true;
        });

        set_exception_handler(static function (Throwable $error) use ($logFile): void {
            self::log($logFile, $error::class, $error->getFile(), $error->getLine());
            self::respond();
            if (PHP_SAPI === 'cli') {
                exit(1);
            }
        });

        register_shutdown_function(static function () use ($logFile): void {
            $error = error_get_last();
            $fatalTypes = E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR;
            if ($error !== null && ($error['type'] & $fatalTypes)) {
                self::log($logFile, "PHP fatal {$error['type']}", $error['file'], $error['line']);
                self::respond();
            }
        });
    }

    private static function log(string $logFile, string $type, string $file, int $line): void
    {
        // Pesan mentah dan stack trace dapat membawa data sensitif.
        $entry = sprintf("[%s] %s di %s:%d\n", date('c'), $type, basename($file), $line);
        if (@file_put_contents($logFile, $entry, FILE_APPEND | LOCK_EX) === false) {
            error_log(rtrim($entry));
        }
    }

    private static function respond(): void
    {
        $message = "Terjadi kesalahan internal.\n";
        if (PHP_SAPI === 'cli') {
            file_put_contents('php://stderr', $message);
            return;
        }

        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: text/plain; charset=UTF-8');
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: no-store');
            echo $message;
        }
    }
}
