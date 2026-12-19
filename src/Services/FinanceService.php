<?php
declare(strict_types=1);
namespace Torque\Services;
use Torque\Core\Db;
use PDO;

/** Financeiro em centavos inteiros: saldo, estorno, idempotência, orçamento+itens. */
final class FinanceService
{
    public static function paidForOrder(int $orderId): int
    {
        $st = Db::pdo()->prepare('SELECT COALESCE(SUM(amount_cents),0) FROM payments WHERE order_id=?');
        $st->execute([$orderId]); return (int)$st->fetchColumn();
    }
    public static function refundedForOrder(int $orderId): int
    {
        $st = Db::pdo()->prepare('SELECT COALESCE(SUM(amount_cents),0) FROM refunds WHERE order_id=?');
        $st->execute([$orderId]); return (int)$st->fetchColumn();
    }
    public static function netPaidForOrder(int $orderId): int
    { return self::paidForOrder($orderId) - self::refundedForOrder($orderId); }
    public static function balance(array $order): int
    { return max(0, (int)$order['budget_cents'] - self::netPaidForOrder((int)$order['id'])); }

    public static function addPayment(int $orderId, int $amountCents, string $method, string $note = '', ?string $idempotencyKey = null): int
    {
        if ($amountCents <= 0) throw new \InvalidArgumentException('Valor inválido.');
        $method = in_array($method, ['Pix','Cartão','Dinheiro','Transferência'], true) ? $method : 'Pix';
        $pdo = Db::pdo(); $pdo->exec('BEGIN IMMEDIATE');
        try {
            if ($idempotencyKey) {
                $st = $pdo->prepare('SELECT id,order_id,amount_cents FROM payments WHERE idempotency_key=?'); $st->execute([$idempotencyKey]);
                if ($prev = $st->fetch()) {
                    if ((int)$prev['order_id'] !== $orderId || (int)$prev['amount_cents'] !== $amountCents)
                        throw new \RuntimeException('Chave de idempotência já usada em outro pagamento.');
                    $pdo->exec('COMMIT'); return (int)$prev['id'];
                }
            }
            $st = $pdo->prepare('SELECT * FROM orders WHERE id=?'); $st->execute([$orderId]); $order = $st->fetch();
            if (!$order) throw new \InvalidArgumentException('Ordem não encontrada.');
            if ($order['stage'] === 'cancelado') throw new \RuntimeException('Ordem cancelada não recebe pagamento.');
            if ((int)$order['budget_cents'] <= 0) throw new \RuntimeException('Ordem sem orçamento fechado.');
            if (self::netPaidForOrder($orderId) + $amountCents > (int)$order['budget_cents'])
                throw new \RuntimeException('Pagamento acima do saldo da ordem.');
            $pdo->prepare('INSERT INTO payments(order_id,amount_cents,method,paid_at,note,idempotency_key) VALUES(?,?,?,?,?,?)')
                ->execute([$orderId,$amountCents,$method,date('Y-m-d'),$note ?: null,$idempotencyKey]);
            $id = (int)$pdo->lastInsertId();
            $pdo->exec('COMMIT'); return $id;
        } catch (\Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
    }

    public static function refund(int $orderId, int $amountCents, string $method = 'Pix', string $note = ''): int
    {
        if ($amountCents <= 0) throw new \InvalidArgumentException('Valor de estorno inválido.');
        $method = in_array($method, ['Pix','Cartão','Dinheiro','Transferência'], true) ? $method : 'Pix';
        $pdo = Db::pdo(); $pdo->exec('BEGIN IMMEDIATE');
        try {
            $st = $pdo->prepare('SELECT id FROM orders WHERE id=?'); $st->execute([$orderId]);
            if (!$st->fetch()) throw new \InvalidArgumentException('Ordem não encontrada.');
            if ($amountCents > self::netPaidForOrder($orderId))
                throw new \RuntimeException('Estorno maior que o recebido líquido.');
            $pdo->prepare('INSERT INTO refunds(order_id,amount_cents,method,paid_at,note) VALUES(?,?,?,?,?)')
                ->execute([$orderId,$amountCents,$method,date('Y-m-d'),$note ?: null]);
            $id = (int)$pdo->lastInsertId(); $pdo->exec('COMMIT'); return $id;
        } catch (\Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
    }

    /** Invalida aceites anteriores (clique/assinatura) dentro da transação
        corrente: orçamento novo nunca herda aprovação de valor antigo. */
    public static function invalidateApprovals(PDO $pdo, int $orderId, string $reason): void
    {
        $pdo->prepare("UPDATE budget_approvals SET status='invalidada',invalidated_at=CURRENT_TIMESTAMP,invalidation_reason=? WHERE order_id=? AND status='valida'")
            ->execute([$reason,$orderId]);
        $pdo->prepare("UPDATE signatures SET status='invalidada' WHERE order_id=? AND status='valida'")
            ->execute([$orderId]);
    }

    public static function setBudget(int $orderId, int $cents, ?array $items = null): void
    {
        if ($cents < 0) throw new \InvalidArgumentException('Orçamento inválido.');
        $pdo = Db::pdo(); $pdo->exec('BEGIN IMMEDIATE');
        try {
            $st = $pdo->prepare('SELECT * FROM orders WHERE id=?'); $st->execute([$orderId]); $order = $st->fetch();
            if (!$order) throw new \InvalidArgumentException('Ordem não encontrada.');
            if ($order['stage'] === 'cancelado') throw new \RuntimeException('Ordem cancelada não muda orçamento.');
            if ($items !== null && $items) {
                $sum = 0; foreach ($items as $it) $sum += (int)$it['qty'] * (int)$it['amount_cents'];
                if ($sum !== $cents) throw new \RuntimeException('Itens não somam o orçamento.');
            }
            if ($cents < self::netPaidForOrder($orderId))
                throw new \RuntimeException('Orçamento menor que o já pago líquido.');
            if ((int)$order['budget_approved'] === 1 && ($cents !== (int)$order['budget_cents'] || $items !== null))
                self::invalidateApprovals($pdo, $orderId, 'Orçamento alterado após o aceite; novo aceite necessário.');
            $unchanged = $cents === (int)$order['budget_cents'] && $items === null;
            $pdo->prepare('UPDATE orders SET budget_cents=?,budget_approved=?,benefits_applied=?,updated_at=CURRENT_TIMESTAMP WHERE id=?')
                ->execute([$cents, $unchanged ? (int)$order['budget_approved'] : 0,
                    $unchanged ? (int)($order['benefits_applied'] ?? 0) : 0, $orderId]);
            if ($items !== null) {
                $pdo->prepare('DELETE FROM order_items WHERE order_id=?')->execute([$orderId]);
                $ins = $pdo->prepare('INSERT INTO order_items(order_id,description,qty,amount_cents) VALUES(?,?,?,?)');
                foreach ($items as $it) $ins->execute([$orderId,mb_substr((string)$it['description'],0,160),max(1,(int)$it['qty']),(int)$it['amount_cents']]);
            }
            $pdo->exec('COMMIT');
        } catch (\Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
    }

    public static function parseItems(string $raw): ?array
    {
        $raw = trim($raw); if ($raw === '') return null;
        $items = [];
        foreach (preg_split('/\R/', $raw) as $line) {
            $line = trim($line); if ($line === '') continue;
            $parts = array_map('trim', explode(';', $line));
            if (count($parts) !== 3) throw new \InvalidArgumentException('Item inválido: usa descricao;quantidade;valor por linha.');
            $qty = filter_var($parts[1], FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>999]]);
            if ($qty === false) throw new \InvalidArgumentException('Quantidade inválida nos itens.');
            $items[] = ['description'=>$parts[0],'qty'=>$qty,'amount_cents'=>parse_brl($parts[2])];
        }
        return $items ?: null;
    }

    public static function summary(): array
    {
        $pdo = Db::pdo();
        $gross = (int)$pdo->query("SELECT COALESCE(SUM(p.amount_cents),0) FROM payments p JOIN orders o ON o.id=p.order_id WHERE o.stage<>'cancelado'")->fetchColumn();
        // Estornos separados por status: o de OS cancelada quita o devido,
        // não abate o recebido das ordens ativas (e vice-versa).
        $refundsActive = (int)$pdo->query("SELECT COALESCE(SUM(r.amount_cents),0) FROM refunds r JOIN orders o ON o.id=r.order_id WHERE o.stage<>'cancelado'")->fetchColumn();
        $refundsCancelled = (int)$pdo->query("SELECT COALESCE(SUM(r.amount_cents),0) FROM refunds r JOIN orders o ON o.id=r.order_id WHERE o.stage='cancelado'")->fetchColumn();
        $cancelledPaid = (int)$pdo->query("SELECT COALESCE(SUM(p.amount_cents),0) FROM payments p JOIN orders o ON o.id=p.order_id WHERE o.stage='cancelado'")->fetchColumn();
        $received = $gross - $refundsActive;
        $expenses = (int)$pdo->query('SELECT COALESCE(SUM(amount_cents),0) FROM expenses')->fetchColumn();
        $contracted = (int)$pdo->query("SELECT COALESCE(SUM(budget_cents),0) FROM orders WHERE stage<>'cancelado'")->fetchColumn();
        return ['received'=>$received,'gross_received'=>$gross,'refunds'=>$refundsActive+$refundsCancelled,
            'refunds_active'=>$refundsActive,'refunds_cancelled'=>$refundsCancelled,
            'refund_due'=>max(0,$cancelledPaid-$refundsCancelled),'expenses'=>$expenses,
            'net'=>$received-$expenses,'contracted'=>$contracted,
            'pending'=>max(0,$contracted-$received)];
    }
}
