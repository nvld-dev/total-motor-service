<?php
declare(strict_types=1);

use App\Helpers\Database;
use App\Models\LicensePlate;
use App\Repositories\VehicleRepository;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
if ($argc > 2 || ($argv[1] ?? '--dry-run') !== '--dry-run') {
    fwrite(STDERR, "Gunakan php database/audit-license-plates.php --dry-run.\n");
    exit(2);
}

$config = require dirname(__DIR__) . '/app/bootstrap.php';
$pdo = Database::connect(Database::settingsForLocalTools($config['environment']));
$vehicles = new VehicleRepository($pdo);
$pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
$pdo->beginTransaction();
try {
    $records = $vehicles->plateRecords();
    $conflicts = $vehicles->plateConflictIds();
    $changed = [];
    $invalid = [];
    foreach ($records as $record) {
        $stored = $record['no_polisi'];
        $formatted = LicensePlate::format($stored);
        if (!LicensePlate::isValid($formatted)) {
            $invalid[] = $record['id_kendaraan'];
        } elseif ($stored !== $formatted) {
            $changed[] = $record['id_kendaraan'];
        }
    }
    $pdo->commit();
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

echo json_encode([
    'mode' => 'dry-run',
    'total' => count($records),
    'needs_format' => count($changed),
    'format_ids' => $changed,
    'conflict_ids' => $conflicts,
    'invalid_ids' => $invalid,
], JSON_THROW_ON_ERROR) . PHP_EOL;
exit($conflicts === [] && $invalid === [] ? 0 : 1);
