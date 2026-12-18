<?php
declare(strict_types=1);
namespace Torque\Services;
use Torque\Core\Db;

/**
 * Garagem viva: estado operacional real da oficina a partir das ordens.
 * Público mostra veículo anonimizado (modelo + placa mascarada); o cliente
 * logado vê a própria ordem com eventos, fotos e aprovação.
 */
final class GarageService
{
    public const STAGES = ['recebido','diagnostico','aguardando_peca','em_servico','pronto','entregue'];
    public static function progress(string $stage): int
    {
        $i = array_search($stage, self::STAGES, true);
        return $i === false ? 0 : (int)round(($i + 1) / count(self::STAGES) * 100);
    }
    public static function plateMask(?string $plate): string
    {
        $p = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)$plate));
        return strlen($p) >= 4 ? substr($p, 0, 3) . '•' . substr($p, -2) : '•••';
    }
    /** Quadro ao vivo: elevadores ocupados agora (ordens abertas). */
    public static function liveBoard(): array
    {
        $rows = Db::pdo()->query(
            "SELECT o.id,o.code,o.stage,o.updated_at,v.brand,v.model,v.plate,v.zone,m.name mechanic,s.name service,
                    (SELECT COUNT(*) FROM order_events e WHERE e.order_id=o.id) events
             FROM orders o JOIN vehicles v ON v.id=o.vehicle_id
             LEFT JOIN mechanics m ON m.id=o.mechanic_id LEFT JOIN services s ON s.id=o.service_id
             WHERE o.stage NOT IN('entregue','cancelado') ORDER BY o.updated_at DESC, o.id DESC")->fetchAll();
        $bays = [];
        foreach ($rows as $i => $r) {
            $bays[] = [
                'bay' => 'Elevador ' . str_pad((string)($i + 1), 2, '0', STR_PAD_LEFT),
                'vehicle' => trim($r['brand'] . ' ' . $r['model']),
                'plate' => self::plateMask($r['plate']),
                'zone' => $r['zone'], 'stage' => $r['stage'], 'stage_label' => stage_label($r['stage']),
                'progress' => self::progress($r['stage']),
                'mechanic' => $r['mechanic'] ?? 'a definir',
                'service' => $r['service'] ?? 'Diagnóstico',
                'events' => (int)$r['events'],
                'updated_at' => $r['updated_at'],
                'photo' => $r['zone'] === 'moto' ? '/assets/img/moto.webp' : '/assets/img/carro.webp',
            ];
        }
        $counts = [];
        foreach (self::STAGES as $s) $counts[$s] = 0;
        foreach ($rows as $r) if (isset($counts[$r['stage']])) $counts[$r['stage']]++;
        return ['bays'=>$bays,'counts'=>$counts,'total'=>count($bays),
                'generated_at'=>(new \DateTimeImmutable('now', new \DateTimeZone('America/Recife')))->format('H:i:s')];
    }
    public static function eventsFor(int $orderId): array
    {
        $st = Db::pdo()->prepare('SELECT * FROM order_events WHERE order_id=? ORDER BY created_at DESC,id DESC');
        $st->execute([$orderId]);
        return $st->fetchAll();
    }
    /** Mecânico publica atualização (nota + foto) — cliente vê na hora. */
    public static function addEvent(int $orderId, string $title, string $note, ?string $photo, string $author): int
    {
        $title = trim($title); $note = trim($note);
        if ($title === '') throw new \InvalidArgumentException('Informe o título da atualização.');
        $st = Db::pdo()->prepare('SELECT id FROM orders WHERE id=?'); $st->execute([$orderId]);
        if (!$st->fetch()) throw new \InvalidArgumentException('Ordem não encontrada.');
        Db::pdo()->prepare('INSERT INTO order_events(order_id,title,note,photo,author) VALUES(?,?,?,?,?)')
            ->execute([$orderId, mb_substr($title,0,120), mb_substr($note,0,600) ?: null, $photo, $author]);
        Db::pdo()->prepare('UPDATE orders SET updated_at=CURRENT_TIMESTAMP WHERE id=?')->execute([$orderId]);
        return (int)Db::pdo()->lastInsertId();
    }
}
