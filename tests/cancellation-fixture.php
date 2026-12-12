<?php
declare(strict_types=1);

use App\Helpers\Database;
use App\Services\TransactionService;

if (PHP_SAPI !== 'cli' || !isset($fixture, $db)) {
    http_response_code(404);
    exit;
}

final class CancellationFixtureStatement extends PDOStatement
{
    private static int $hits = 0;

    protected function __construct(private readonly string $failure, private readonly int $attempt)
    {
    }

    public function execute(?array $params = null): bool
    {
        if (str_starts_with($this->queryString, $this->failure) && ++self::$hits === $this->attempt) {
            throw new PDOException('Injeksi rollback pembatalan/refund.');
        }
        return parent::execute($params);
    }
}

$input = json_decode((string) fgets(STDIN), true, 32, JSON_THROW_ON_ERROR);
$failures = [
    'stok' => ['INSERT INTO persediaan', 2, 'cancel'],
    'batal' => ["UPDATE transaksi SET status_transaksi = 'batal'", 1, 'cancel'],
    'kunci_batal' => ['UPDATE idempotency_keys SET fingerprint', 1, 'cancel'],
    'refund' => ['INSERT INTO pembayaran', 1, 'recordRefund'],
    'kunci_refund' => ['UPDATE idempotency_keys SET fingerprint', 1, 'recordRefund'],
];
[$sql, $attempt, $method] = $failures[$argv[3]] ?? throw new RuntimeException('Injeksi fixture tidak valid.');
$writer = Database::connect(Database::settingsForLocalTools('test'));
$writer->setAttribute(PDO::ATTR_STATEMENT_CLASS, [CancellationFixtureStatement::class, [$sql, $attempt]]);
try {
    (new TransactionService($writer))->$method($fixture->user, $input['key'], $input['payload']);
} catch (PDOException $error) {
    if ($error->getMessage() === 'Injeksi rollback pembatalan/refund.' && !$writer->inTransaction()) {
        return $fixture->keySaved($input['key']) === 0;
    }
    throw $error;
}
throw new RuntimeException('Injeksi rollback tidak terjadi.');
