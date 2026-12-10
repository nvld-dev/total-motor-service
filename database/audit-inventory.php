<?php
declare(strict_types=1);

use App\Helpers\Database;
use App\Repositories\InventoryAuditRepository;
use App\Repositories\InventoryRepository;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$config = require dirname(__DIR__) . '/app/bootstrap.php';
$pdo = Database::connect(Database::settingsForLocalTools($config['environment']));
$repository = new InventoryRepository($pdo);
$pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
$pdo->beginTransaction();
try {
    $summary = $repository->summary();
    $checks = $repository->allocationDiscrepancies() + (new InventoryAuditRepository($pdo))->discrepancies();
    $pdo->commit();
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

echo json_encode(['mode' => 'read-only', 'environment' => $config['environment']] + $summary + $checks, JSON_THROW_ON_ERROR) . PHP_EOL;
exit(array_sum($checks) + (int) $summary['mismatches'] === 0 ? 0 : 1);
