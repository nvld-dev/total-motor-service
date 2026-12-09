<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;
use PDOStatement;

final class ServiceItemRepository
{
    private const REFERENCES = 'SELECT 1 FROM transaksi_detail WHERE id_jasa = j.id_jasa';

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function summary(): array
    {
        return $this->query('SELECT COUNT(*) AS total, COUNT(CASE WHEN is_active = 1 THEN 1 END) AS active,
            COUNT(CASE WHEN is_active = 0 THEN 1 END) AS inactive FROM jasa')->fetch();
    }

    public function count(string $search, string $status): int
    {
        [$where, $parameters] = $this->filters($search, $status);
        return (int) $this->query("SELECT COUNT(*) FROM jasa AS j $where", $parameters)->fetchColumn();
    }

    public function page(string $search, string $status, int $limit, int $offset): array
    {
        [$where, $parameters] = $this->filters($search, $status);
        return $this->query(
            'SELECT j.*, EXISTS(' . self::REFERENCES . ") AS has_references
            FROM jasa AS j $where ORDER BY nama_jasa, id_jasa LIMIT ? OFFSET ?",
            [...$parameters, $limit, $offset],
        )->fetchAll();
    }

    public function find(int $id, bool $lock = false): ?array
    {
        return $this->query('SELECT * FROM jasa WHERE id_jasa = ?' . ($lock ? ' FOR UPDATE' : ''), [$id])->fetch() ?: null;
    }

    public function transactionCount(int $id): int
    {
        return (int) $this->query(
            'SELECT COUNT(DISTINCT id_transaksi) FROM transaksi_detail WHERE id_jasa = ?', [$id],
        )->fetchColumn();
    }

    public function hasReferences(int $id): bool
    {
        return (bool) $this->query('SELECT EXISTS(SELECT 1 FROM transaksi_detail WHERE id_jasa = ?)', [$id])->fetchColumn();
    }

    public function insert(string $name, string $price): int
    {
        $this->query('INSERT INTO jasa (nama_jasa, harga, is_active) VALUES (?, ?, 1)', [$name, $price]);
        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, string $name, string $price): void
    {
        $this->query('UPDATE jasa SET nama_jasa = ?, harga = ? WHERE id_jasa = ?', [$name, $price, $id]);
    }

    public function setActive(int $id, bool $active): void
    {
        $this->query('UPDATE jasa SET is_active = ? WHERE id_jasa = ?', [(int) $active, $id]);
    }

    public function delete(int $id): void
    {
        $this->query('DELETE FROM jasa WHERE id_jasa = ?', [$id]);
    }

    private function filters(string $search, string $status): array
    {
        $conditions = [];
        $parameters = [];
        if ($search !== '') {
            $conditions[] = "j.nama_jasa LIKE ? ESCAPE '!'";
            $parameters[] = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        }
        if ($status !== '') {
            $conditions[] = 'j.is_active = ?';
            $parameters[] = (int) ($status === 'aktif');
        }
        return [$conditions === [] ? '' : 'WHERE ' . implode(' AND ', $conditions), $parameters];
    }

    private function query(string $sql, array $parameters = []): PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        foreach ($parameters as $index => $value) {
            $statement->bindValue($index + 1, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $statement->execute();
        return $statement;
    }
}
