<?php
declare(strict_types=1);

namespace App\Helpers;

use Closure;
use PDO;

final class ReadSnapshot
{
    public static function run(PDO $pdo, Closure $read): array
    {
        $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $pdo->beginTransaction();
        try {
            $data = $read();
            $pdo->commit();
            return $data;
        } finally {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        }
    }
}
