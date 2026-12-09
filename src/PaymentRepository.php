<?php

declare(strict_types=1);

namespace Sample;

use PDO;

final class PaymentRepository
{
    public function __construct(private readonly PDO $pdo)
    {
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    public function migrate(): void
    {
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS payments (
            order_id TEXT PRIMARY KEY,
            amount_minor INTEGER NOT NULL,
            status TEXT NOT NULL,
            created_at INTEGER NOT NULL
        )');
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS webhook_events (
            event_id TEXT PRIMARY KEY,
            received_at INTEGER NOT NULL
        )');
    }

    public function create(string $orderId, int $amountMinor, int $createdAt): void
    {
        $stmt = $this->pdo->prepare('INSERT INTO payments (order_id, amount_minor, status, created_at) VALUES (?, ?, ?, ?)');
        $stmt->execute([$orderId, $amountMinor, PaymentStatus::Pending->value, $createdAt]);
    }

    public function begin(): void
    {
        $this->pdo->beginTransaction();
    }

    public function commit(): void
    {
        $this->pdo->commit();
    }

    public function rollBack(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    /** Returns false when the event id was already recorded (duplicate delivery). */
    public function registerEvent(string $eventId, int $now): bool
    {
        $stmt = $this->pdo->prepare('INSERT OR IGNORE INTO webhook_events (event_id, received_at) VALUES (?, ?)');
        $stmt->execute([$eventId, $now]);

        return $stmt->rowCount() === 1;
    }

    /** @return array{status: PaymentStatus, amount_minor: int}|null */
    public function find(string $orderId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT status, amount_minor FROM payments WHERE order_id = ?');
        $stmt->execute([$orderId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row) || !is_string($row['status'] ?? null) || !is_int($row['amount_minor'] ?? null)) {
            return null;
        }

        return ['status' => PaymentStatus::from($row['status']), 'amount_minor' => $row['amount_minor']];
    }

    public function updateStatus(string $orderId, PaymentStatus $from, PaymentStatus $to): bool
    {
        $stmt = $this->pdo->prepare('UPDATE payments SET status = ? WHERE order_id = ? AND status = ?');
        $stmt->execute([$to->value, $orderId, $from->value]);

        return $stmt->rowCount() === 1;
    }

    /** @return list<string> */
    public function pendingOlderThan(int $timestamp): array
    {
        $stmt = $this->pdo->prepare('SELECT order_id FROM payments WHERE status = ? AND created_at <= ?');
        $stmt->execute([PaymentStatus::Pending->value, $timestamp]);

        $ids = [];
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $id) {
            if (is_string($id)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }
}
