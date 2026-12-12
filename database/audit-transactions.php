<?php
declare(strict_types=1);

use App\Helpers\Database;
use App\Repositories\InventoryAuditRepository;
use App\Repositories\InventoryRepository;
use App\Repositories\TransactionAuditRepository;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$config = require dirname(__DIR__) . '/app/bootstrap.php';
$pdo = Database::connect(Database::settingsForLocalTools($config['environment']));
$transactions = new TransactionAuditRepository($pdo);
$inventory = new InventoryRepository($pdo);
$pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
$pdo->beginTransaction();
try {
    $stock = $inventory->summary();
    $summary = $transactions->summary();
    $checks = $transactions->discrepancies() + $inventory->allocationDiscrepancies()
        + (new InventoryAuditRepository($pdo))->discrepancies();
    $pdo->commit();
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

echo json_encode(['mode' => 'read-only', 'environment' => $config['environment'],
    'transactions' => $summary, 'inventory' => $stock, 'checks' => $checks], JSON_THROW_ON_ERROR) . PHP_EOL;
exit(array_sum($checks) + (int) $stock['mismatches'] === 0 ? 0 : 1);
