<?php
declare(strict_types=1);
namespace Torque\Services;
use Torque\Core\Db;

final class FinanceService
{
    public static function paidForOrder(int $orderId): int
    {
        $st = Db::pdo()->prepare('SELECT COALESCE(SUM(amount_cents),0) FROM payments WHERE order_id=?');
        $st->execute([$orderId]); return (int)$st->fetchColumn();
    }
    public static function balance(array $order): int { return max(0, (int)$order['budget_cents'] - self::paidForOrder((int)$order['id'])); }

    public static function addPayment(int $orderId, int $amountCents, string $method, string $note = ''): void
    {
        if ($amountCents <= 0) throw new \InvalidArgumentException('Valor inválido.');
        $pdo = Db::pdo(); $pdo->exec('BEGIN IMMEDIATE');
        try {
            $st = $pdo->prepare('SELECT * FROM orders WHERE id=?'); $st->execute([$orderId]); $order = $st->fetch();
            if (!$order) throw new \InvalidArgumentException('Ordem não encontrada.');
            $paid = self::paidForOrder($orderId);
            if ($paid + $amountCents > (int)$order['budget_cents']) throw new \RuntimeException('Pagamento acima do saldo da ordem.');
            $pdo->prepare('INSERT INTO payments(order_id,amount_cents,method,paid_at,note) VALUES(?,?,?,?,?)')
                ->execute([$orderId,$amountCents,$method,date('Y-m-d'),$note ?: null]);
            $pdo->exec('COMMIT');
        } catch (\Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
    }
    public static function summary(): array
    {
        $pdo = Db::pdo();
        $received = (int)$pdo->query('SELECT COALESCE(SUM(amount_cents),0) FROM payments')->fetchColumn();
        $expenses = (int)$pdo->query('SELECT COALESCE(SUM(amount_cents),0) FROM expenses')->fetchColumn();
        $contracted = (int)$pdo->query("SELECT COALESCE(SUM(budget_cents),0) FROM orders WHERE stage<>'cancelado'")->fetchColumn();
        return ['received'=>$received,'expenses'=>$expenses,'net'=>$received-$expenses,'contracted'=>$contracted,'pending'=>max(0,$contracted-$received)];
    }
}
