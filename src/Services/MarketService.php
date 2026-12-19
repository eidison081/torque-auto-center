<?php
declare(strict_types=1);
namespace Torque\Services;
use Torque\Core\Db;

/** Mercado Torque: compramos seu veículo, peças injeção/carburado e troca da peça velha. */
final class MarketService
{
    public static function catalog(string $system = '', string $zone = '', string $q = ''): array
    {
        $where = ['1=1']; $args = [];
        if (in_array($system, ['injecao','carburado','geral'], true)) { $where[] = 'system=?'; $args[] = $system; }
        if (in_array($zone, ['carro','moto','ambos'], true)) { $where[] = "(zone=? OR zone='ambos')"; $args[] = $zone; }
        if (trim($q) !== '') { $where[] = '(name LIKE ? OR application LIKE ? OR sku LIKE ?)'; $like = '%' . trim($q) . '%'; array_push($args, $like, $like, $like); }
        $st = Db::pdo()->prepare('SELECT * FROM parts WHERE ' . implode(' AND ', $where) . ' ORDER BY system,zone,name');
        $st->execute($args);
        return $st->fetchAll();
    }

    public static function estimateVehicle(array $in): array
    {
        $zone = ($in['zone'] ?? '') === 'moto' ? 'moto' : 'carro';
        $year = (int)($in['year'] ?? 0); $km = (int)($in['km'] ?? 0);
        $condition = in_array($in['condition'] ?? '', ['excelente','bom','regular','precisa_reparo','nao_roda'], true) ? $in['condition'] : 'regular';
        $now = (int)date('Y');
        if ($year < 1960 || $year > $now + 1) throw new \RuntimeException('Ano do veículo inválido.');
        if ($km < 0 || $km > 999999) throw new \RuntimeException('Km inválido.');
        $age = max(0, $now - $year);
        $base = $zone === 'moto' ? 2800000 : 9500000; // referência demonstrativa, não tabela real
        $value = $base * pow(0.92, $age);
        $value *= max(0.35, 1 - ($km / ($zone === 'moto' ? 180000 : 350000)) * 0.45);
        $value *= ['excelente'=>1.08,'bom'=>1.0,'regular'=>0.82,'precisa_reparo'=>0.58,'nao_roda'=>0.35][$condition];
        $mid = max($zone === 'moto' ? 120000 : 350000, (int)round($value / 100) * 100);
        return ['zone'=>$zone,'year'=>$year,'km'=>$km,'condition'=>$condition,
            'min_cents'=>(int)round($mid * 0.88 / 100) * 100,
            'max_cents'=>(int)round($mid * 1.12 / 100) * 100];
    }

    public static function submitVehicleOffer(array $in): array
    {
        $name = trim((string)($in['name'] ?? '')); $phone = digits((string)($in['phone'] ?? ''));
        $brand = trim((string)($in['brand'] ?? '')); $model = trim((string)($in['model'] ?? ''));
        if (mb_strlen($name) < 3 || strlen($phone) < 10 || $brand === '' || $model === '')
            throw new \RuntimeException('Preenche nome, telefone válido, marca e modelo.');
        $est = self::estimateVehicle($in);
        $asking = isset($in['asking']) && $in['asking'] !== '' ? parse_brl((string)$in['asking']) : null;
        if ($asking !== null && ($asking <= 0 || $asking > 200000000)) throw new \RuntimeException('Valor pedido inválido.');
        $code = 'COMPRA-' . strtoupper(bin2hex(random_bytes(3)));
        Db::pdo()->prepare('INSERT INTO vehicle_offers(code,name,phone,zone,brand,model,year,km,condition,asking_cents,estimate_min_cents,estimate_max_cents,notes) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$code,$name,$phone,$est['zone'],$brand,$model,$est['year'],$est['km'],$est['condition'],$asking,
                $est['min_cents'],$est['max_cents'],mb_substr(trim((string)($in['notes'] ?? '')),0,500) ?: null]);
        return $est + ['code'=>$code,'brand'=>$brand,'model'=>$model,'status'=>'nova'];
    }

    public static function reservePart(array $in): array
    {
        $name = trim((string)($in['name'] ?? '')); $phone = digits((string)($in['phone'] ?? ''));
        $partId = (int)($in['part_id'] ?? 0); $qty = (int)($in['qty'] ?? 1); if ($qty < 1 || $qty > 5) throw new \RuntimeException('Quantidade de reserva entre 1 e 5.');
        if (mb_strlen($name) < 3 || strlen($phone) < 10) throw new \RuntimeException('Preenche nome e telefone válido para reservar.');
        $pdo = Db::pdo(); $pdo->exec('BEGIN IMMEDIATE');
        try {
            $st = $pdo->prepare('SELECT * FROM parts WHERE id=?'); $st->execute([$partId]); $part = $st->fetch();
            if (!$part) throw new \RuntimeException('Peça não encontrada.');
            if ((int)$part['stock'] < $qty) throw new \RuntimeException('Sem estoque suficiente para essa reserva.');
            $upd = $pdo->prepare('UPDATE parts SET stock=stock-? WHERE id=? AND stock>=?'); $upd->execute([$qty,$partId,$qty]);
            if (!$upd->rowCount()) throw new \RuntimeException('Estoque acabou de mudar. Tenta de novo.');
            $code = 'PECA-' . strtoupper(bin2hex(random_bytes(3)));
            $pdo->prepare('INSERT INTO part_requests(code,part_id,name,phone,qty,status) VALUES(?,?,?,?,?,?)')
                ->execute([$code,$partId,$name,$phone,$qty,'reservada']);
            $pdo->prepare('INSERT INTO stock_moves(part_id,qty,reason) VALUES(?,?,?)')->execute([$partId,-$qty,'Reserva ' . $code]);
            $pdo->exec('COMMIT');
            return ['code'=>$code,'part'=>$part['name'],'qty'=>$qty,'stock_left'=>(int)$part['stock']-$qty];
        } catch (\Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
    }

    public static function tradeIn(array $in): array
    {
        $name = trim((string)($in['name'] ?? '')); $phone = digits((string)($in['phone'] ?? ''));
        $condition = in_array($in['condition'] ?? '', ['reutilizavel','recuperavel','sucata'], true) ? $in['condition'] : 'recuperavel';
        if (mb_strlen($name) < 3 || strlen($phone) < 10) throw new \RuntimeException('Preenche nome e telefone válido para a troca.');
        $part = null; $partId = (int)($in['part_id'] ?? 0);
        if ($partId > 0) {
            $st = Db::pdo()->prepare('SELECT * FROM parts WHERE id=?'); $st->execute([$partId]); $part = $st->fetch() ?: null;
            if (!$part) throw new \RuntimeException('Peça nova não encontrada.');
        }
        $pct = ['reutilizavel'=>25,'recuperavel'=>18,'sucata'=>8][$condition];
        $price = $part ? (int)($part['sale_cents'] ?: $part['cost_cents']) : 50000;
        $credit = min(45000, (int)floor($price * $pct / 100 / 100) * 100);
        $code = 'TROCA-' . strtoupper(bin2hex(random_bytes(3)));
        Db::pdo()->prepare('INSERT INTO part_tradeins(code,name,phone,part_id,category,condition,discount_pct,credit_cents,status) VALUES(?,?,?,?,?,?,?,?,?)')
            ->execute([$code,$name,$phone,$part ? (int)$part['id'] : null,
                mb_substr(trim((string)($in['category'] ?? ($part['name'] ?? 'Peça usada'))),0,120),$condition,$pct,$credit,'nova']);
        return ['code'=>$code,'discount_pct'=>$pct,'credit_cents'=>$credit,'price_cents'=>$price,
            'final_cents'=>max(0,$price-$credit),'part'=>$part['name'] ?? null];
    }

    public static function adminBoard(): array
    {
        $pdo = Db::pdo();
        return [
            'offers' => $pdo->query('SELECT * FROM vehicle_offers ORDER BY id DESC')->fetchAll(),
            'requests' => $pdo->query('SELECT r.*,p.name part_name,p.sku FROM part_requests r JOIN parts p ON p.id=r.part_id ORDER BY r.id DESC')->fetchAll(),
            'tradeins' => $pdo->query('SELECT t.*,p.name part_name FROM part_tradeins t LEFT JOIN parts p ON p.id=t.part_id ORDER BY t.id DESC')->fetchAll(),
        ];
    }

    public static function updateStatus(string $kind, int $id, string $status): void
    {
        $map = [
            'offer' => ['vehicle_offers',['nova','avaliando','proposta','comprado','recusado']],
            'tradein' => ['part_tradeins',['nova','aprovada','recebida','recusada']],
            'request' => ['part_requests',['reservada','retirada','cancelada']],
        ];
        if (!isset($map[$kind]) || !in_array($status,$map[$kind][1],true)) throw new \RuntimeException('Status inválido.');
        [$table] = $map[$kind]; $pdo = Db::pdo(); $pdo->exec('BEGIN IMMEDIATE');
        try {
            $st = $pdo->prepare("SELECT * FROM $table WHERE id=?"); $st->execute([$id]); $row = $st->fetch();
            if (!$row) throw new \RuntimeException('Registro não encontrado.');
            if ($kind === 'request' && $status === 'cancelada' && $row['status'] === 'reservada') {
                $pdo->prepare('UPDATE parts SET stock=stock+? WHERE id=?')->execute([(int)$row['qty'],(int)$row['part_id']]);
                $pdo->prepare('INSERT INTO stock_moves(part_id,qty,reason) VALUES(?,?,?)')->execute([(int)$row['part_id'],(int)$row['qty'],'Cancelamento reserva ' . $row['code']]);
            }
            $allowed = [
                'offer' => ['nova'=>['avaliando','recusado'],'avaliando'=>['proposta','recusado'],'proposta'=>['comprado','recusado'],'comprado'=>[],'recusado'=>[]],
                'tradein' => ['nova'=>['aprovada','recusada'],'aprovada'=>['recebida','recusada'],'recebida'=>[],'recusada'=>[]],
                'request' => ['reservada'=>['retirada','cancelada'],'retirada'=>[],'cancelada'=>[]],
            ];
            if ($row['status'] !== $status && !in_array($status, $allowed[$kind][$row['status']] ?? [], true))
                throw new \RuntimeException("Transição inválida: {$row['status']} → $status.");
            $pdo->prepare("UPDATE $table SET status=? WHERE id=?")->execute([$status,$id]);
            $pdo->exec('COMMIT');
        } catch (\Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
    }
}
