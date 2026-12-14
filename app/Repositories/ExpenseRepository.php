<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Models\FinancialBucket;
use PDO;
use PDOStatement;

final class ExpenseRepository
{
    private const PERIOD_EXPENSES = 'SELECT tanggal, kategori, metode, jumlah FROM pengeluaran WHERE tanggal >= ? AND tanggal < ?';

    private const FIELDS = 'p.id_pengeluaran, p.id_user, p.tanggal, p.kategori, p.nama_pengeluaran,
        p.jumlah, p.metode, p.keterangan';

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function summary(string $start, string $end): array
    {
        return $this->query(
            'SELECT COUNT(*) AS jumlah_entri, COALESCE(SUM(jumlah), 0.00) AS nominal,
                COALESCE(SUM(CASE WHEN tanggal >= ? AND tanggal < ? THEN jumlah END), 0.00) AS bulan_ini
             FROM pengeluaran',
            [$start, $end],
        )->fetch();
    }

    public function categories(): array
    {
        return $this->query('SELECT DISTINCT kategori FROM pengeluaran WHERE kategori <> \'\' ORDER BY kategori', [])
            ->fetchAll(PDO::FETCH_COLUMN);
    }

    public function count(array $filters): int
    {
        [$where, $params] = $this->conditions($filters);
        return (int) $this->query("SELECT COUNT(*) FROM pengeluaran p WHERE $where", $params)->fetchColumn();
    }

    public function page(array $filters, int $limit, int $offset): array
    {
        [$where, $params] = $this->conditions($filters);
        return $this->query(
            'SELECT p.id_pengeluaran, p.tanggal, p.kategori, p.nama_pengeluaran, p.jumlah, p.metode, u.nama AS administrator
             FROM pengeluaran p JOIN users u ON u.id_user = p.id_user WHERE ' . $where .
            ' ORDER BY p.tanggal DESC, p.id_pengeluaran DESC LIMIT ? OFFSET ?',
            [...$params, $limit, $offset],
        )->fetchAll();
    }

    public function find(int $id): ?array
    {
        return $this->query('SELECT ' . self::FIELDS . ', u.nama AS administrator
            FROM pengeluaran p JOIN users u ON u.id_user = p.id_user WHERE p.id_pengeluaran = ?', [$id])->fetch() ?: null;
    }

    public function lock(int $id): ?array
    {
        return $this->query('SELECT ' . self::FIELDS . ' FROM pengeluaran p WHERE p.id_pengeluaran = ? FOR UPDATE', [$id])
            ->fetch() ?: null;
    }

    public function lockActiveAdministrator(int $id): bool
    {
        return $this->query('SELECT id_user FROM users WHERE id_user = ? AND is_active = 1 FOR SHARE', [$id])
            ->fetchColumn() !== false;
    }

    public function create(int $administrator, array $data): int
    {
        $this->query('INSERT INTO pengeluaran (id_user, tanggal, kategori, nama_pengeluaran, jumlah, metode, keterangan)
            VALUES (?, ?, ?, ?, ?, ?, ?)', [$administrator, ...$this->values($data)]);
        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, array $data): void
    {
        $this->query('UPDATE pengeluaran SET tanggal = ?, kategori = ?, nama_pengeluaran = ?, jumlah = ?, metode = ?,
            keterangan = ? WHERE id_pengeluaran = ?', [...$this->values($data), $id]);
    }

    /**
     * Read the half-open interval [start, end) using WIB DATETIME boundaries.
     * Amounts are DECIMAL strings at stored precision. Totals may exceed the capacity of a single row.
     */
    public function periodSummary(string $start, string $end): array
    {
        $groups = $this->query(
            'WITH periode AS (' . self::PERIOD_EXPENSES . ")
            SELECT 'total' AS grup, NULL AS label, COUNT(*) AS jumlah_entri,
                COALESCE(SUM(jumlah), 0.00) AS nominal FROM periode
            UNION ALL
            SELECT 'kategori', kategori, COUNT(*), SUM(jumlah) FROM periode GROUP BY kategori
            UNION ALL
            SELECT 'metode', metode, COUNT(*), SUM(jumlah) FROM periode GROUP BY metode
            ORDER BY grup, label",
            [$start, $end],
        )->fetchAll();

        $result = ['nominal' => '0.00', 'jumlah_entri' => 0, 'kategori' => [], 'metode' => []];
        foreach ($groups as $group) {
            $dimension = $group['grup'];
            if ($dimension === 'total') {
                $result['nominal'] = $group['nominal'];
                $result['jumlah_entri'] = (int) $group['jumlah_entri'];
            } else {
                $result[$dimension][] = [
                    $dimension => $group['label'],
                    'nominal' => $group['nominal'],
                    'jumlah_entri' => (int) $group['jumlah_entri'],
                ];
            }
        }

        return $result;
    }

    public function periodByBucket(string $start, string $end, FinancialBucket $bucket): array
    {
        $date = $bucket->sqlDate('tanggal');
        return $this->query("SELECT $date AS bucket, metode, SUM(jumlah) AS nominal FROM ("
            . self::PERIOD_EXPENSES . ') periode GROUP BY bucket, metode', [$start, $end])->fetchAll();
    }

    private function conditions(array $filters): array
    {
        $conditions = ['1 = 1'];
        $params = [];
        if ($filters['q'] !== '') {
            $pattern = '%' . strtr($filters['q'], ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $conditions[] = "(p.nama_pengeluaran LIKE ? ESCAPE '!' OR p.kategori LIKE ? ESCAPE '!')";
            array_push($params, $pattern, $pattern);
        }
        foreach (['kategori', 'metode'] as $key) {
            if ($filters[$key] !== '') {
                $conditions[] = "p.$key = ?";
                $params[] = $filters[$key];
            }
        }
        foreach (['awal' => ['>=', '00:00:00'], 'akhir' => ['<=', '23:59:59']] as $key => [$operator, $time]) {
            if ($filters[$key] !== '') {
                $conditions[] = "p.tanggal $operator ?";
                $params[] = $filters[$key] . ' ' . $time;
            }
        }
        return [implode(' AND ', $conditions), $params];
    }

    private function values(array $data): array
    {
        return [$data['tanggal'], $data['kategori'], $data['nama_pengeluaran'], $data['jumlah'],
            $data['metode'], $data['keterangan']];
    }

    private function query(string $sql, array $params): PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        foreach ($params as $index => $value) {
            $statement->bindValue($index + 1, $value, match (true) {
                $value === null => PDO::PARAM_NULL,
                is_int($value) => PDO::PARAM_INT,
                default => PDO::PARAM_STR,
            });
        }
        $statement->execute();
        return $statement;
    }
}
