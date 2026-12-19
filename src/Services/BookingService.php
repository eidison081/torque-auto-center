<?php
declare(strict_types=1);
namespace Torque\Services;
use Torque\Core\Db;
use PDO;

final class BookingService
{
    public static function compatibleMechanics(array $service): array
    {
        $rows = Db::pdo()->query('SELECT * FROM mechanics WHERE active=1 ORDER BY name')->fetchAll();
        return array_values(array_filter($rows, fn($m) => self::compatible($m, $service)));
    }
    public static function compatible(array $mechanic, array $service): bool
    {
        if (!($mechanic['zone'] === 'ambos' || $mechanic['zone'] === $service['zone'])) return false;
        $skills = array_map('trim', explode(',', $mechanic['skills']));
        return in_array($service['specialty'], $skills, true);
    }
    public static function slots(int $serviceId, string $date, ?int $mechanicId = null): array
    {
        $pdo = Db::pdo();
        $st = $pdo->prepare('SELECT * FROM services WHERE id=? AND active=1'); $st->execute([$serviceId]); $service = $st->fetch();
        if (!$service || !self::validDate($date)) return [];
        $mechanics = self::compatibleMechanics($service);
        if ($mechanicId) $mechanics = array_values(array_filter($mechanics, fn($m) => (int)$m['id'] === $mechanicId));
        $out = [];
        foreach ($mechanics as $m) {
            foreach (self::mechanicSlots($pdo, $m, $service, $date) as $time) $out[] = ['time'=>$time,'mechanic_id'=>(int)$m['id'],'mechanic'=>$m['name']];
        }
        usort($out, fn($a,$b) => [$a['time'],$a['mechanic']] <=> [$b['time'],$b['mechanic']]);
        return $out;
    }
    public static function validDate(string $date): bool
    {
        $tz = new \DateTimeZone('America/Recife');
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, $tz);
        if (!$d || $d->format('Y-m-d') !== $date) return false;
        $today = new \DateTimeImmutable('today', $tz);
        return $d >= $today && $d <= $today->modify('+30 days') && (int)$d->format('N') <= 6;
    }
    private static function mechanicSlots(PDO $pdo, array $m, array $service, string $date): array
    {
        $dow = (int)(new \DateTimeImmutable($date))->format('N');
        if (!in_array((string)$dow, explode(',', $m['work_days']), true)) return [];
        $duration = (int)$service['duration_minutes']; // duração sempre do banco
        $busy = $pdo->prepare("SELECT start_time,end_time FROM appointments WHERE mechanic_id=? AND date=? AND status NOT IN('cancelado')");
        $busy->execute([$m['id'],$date]); $busy = $busy->fetchAll();
        $slots = []; $start = self::mins($m['start_time']); $end = self::mins($m['end_time']);
        $lunchS = self::mins($m['lunch_start']); $lunchE = self::mins($m['lunch_end']);
        $now = new \DateTimeImmutable('now', new \DateTimeZone('America/Recife'));
        for ($t = $start; $t + $duration <= $end; $t += 30) {
            $e = $t + $duration;
            if ($t < $lunchE && $e > $lunchS) continue;
            if ($date === $now->format('Y-m-d') && $t <= (int)$now->format('H') * 60 + (int)$now->format('i')) continue;
            $conflict = false;
            foreach ($busy as $b) if ($t < self::mins($b['end_time']) && $e > self::mins($b['start_time'])) { $conflict = true; break; }
            if (!$conflict) $slots[] = sprintf('%02d:%02d', intdiv($t,60), $t%60);
        }
        return $slots;
    }
    private static function mins(string $t): int { [$h,$m] = array_map('intval', explode(':', $t)); return $h*60+$m; }

    /** Cria agendamento atomicamente. Duração/status nunca vêm do navegador. */
    public static function book(array $input): array
    {
        $pdo = Db::pdo();
        $serviceId = (int)($input['service_id'] ?? 0); $mechanicId = (int)($input['mechanic_id'] ?? $input['chosen_mechanic_id'] ?? 0);
        $date = (string)($input['date'] ?? ''); $time = (string)($input['time'] ?? '');
        $name = trim((string)($input['name'] ?? '')); $phone = digits((string)($input['phone'] ?? ''));
        if ($name === '' || strlen($phone) < 10) throw new \InvalidArgumentException('Informe nome e telefone válido.');
        if (!self::validDate($date) || !preg_match('/^\d{2}:\d{2}$/', $time)) throw new \InvalidArgumentException('Data ou horário inválido.');
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            $st = $pdo->prepare('SELECT * FROM services WHERE id=? AND active=1'); $st->execute([$serviceId]); $service = $st->fetch();
            if (!$service) throw new \InvalidArgumentException('Serviço não encontrado.');
            $candidates = self::compatibleMechanics($service);
            if ($mechanicId) {
                $candidates = array_values(array_filter($candidates, fn($m)=>(int)$m['id']===$mechanicId));
                if (!$candidates) throw new \InvalidArgumentException('Mecânico incompatível com este serviço.');
            }
            if (!$candidates) throw new \InvalidArgumentException('Nenhum mecânico compatível para este serviço.');
            $chosen = null;
            foreach ($candidates as $m) {
                if (in_array($time, self::mechanicSlots($pdo, $m, $service, $date), true)) { $chosen = $m; break; }
            }
            if (!$chosen) throw new \RuntimeException('Horário indisponível. Escolha outro horário.');
            // cliente/veículo
            $st = $pdo->prepare('SELECT * FROM customers WHERE phone=?'); $st->execute([$phone]); $customer = $st->fetch();
            if (!$customer) { $pdo->prepare('INSERT INTO customers(name,phone,email) VALUES(?,?,?)')->execute([$name,$phone,trim((string)($input['email']??'')) ?: null]); $customerId = (int)$pdo->lastInsertId(); }
            else $customerId = (int)$customer['id'];
            $vehicleId = null;
            $model = trim((string)($input['vehicle'] ?? ''));
            if ($model === '') throw new \InvalidArgumentException('Informe o veículo (marca e modelo).');
            if ($model !== '') {
                $parts = preg_split('/\s+/', $model, 2);
                $pdo->prepare('INSERT INTO vehicles(customer_id,zone,brand,model,plate) VALUES(?,?,?,?,?)')
                    ->execute([$customerId,$service['zone'],$parts[0],$parts[1] ?? '',strtoupper(trim((string)($input['plate']??''))) ?: null]);
                $vehicleId = (int)$pdo->lastInsertId();
            }
            $endMins = self::mins($time) + (int)$service['duration_minutes'];
            $end = sprintf('%02d:%02d', intdiv($endMins,60), $endMins%60);
            $code = 'AG-' . strtoupper(bin2hex(random_bytes(4)));
            $pdo->prepare('INSERT INTO appointments(code,customer_id,vehicle_id,service_id,mechanic_id,date,start_time,end_time,status,notes) VALUES(?,?,?,?,?,?,?,?,?,?)')
                ->execute([$code,$customerId,$vehicleId,$serviceId,$chosen['id'],$date,$time,$end,'confirmado',trim((string)($input['notes']??'')) ?: null]);
            $id = (int)$pdo->lastInsertId();
            $pdo->exec('COMMIT');
            return ['id'=>$id,'code'=>$code,'mechanic'=>$chosen['name'],'service'=>$service['name'],'date'=>$date,'time'=>$time,'end'=>$end];
        } catch (\Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
    }

    public static function lookupAppointment(string $code, string $phone): ?array
    {
        $st = Db::pdo()->prepare(
            'SELECT a.*,c.name customer,c.phone,v.brand,v.model,v.plate,s.name service,s.zone,m.name mechanic,
                    o.code order_code
             FROM appointments a JOIN customers c ON c.id=a.customer_id
             LEFT JOIN vehicles v ON v.id=a.vehicle_id JOIN services s ON s.id=a.service_id
             JOIN mechanics m ON m.id=a.mechanic_id LEFT JOIN orders o ON o.appointment_id=a.id
             WHERE a.code=? AND c.phone=?');
        $st->execute([strtoupper(trim($code)), digits($phone)]);
        return $st->fetch() ?: null;
    }

    /** Recebe o veículo: converte agendamento em ordem, uma única vez, transacional. */
    public static function convertToOrder(int $appointmentId): array
    {
        $pdo = Db::pdo(); $pdo->exec('BEGIN IMMEDIATE');
        try {
            $st = $pdo->prepare('SELECT a.*,s.zone FROM appointments a JOIN services s ON s.id=a.service_id WHERE a.id=?');
            $st->execute([$appointmentId]); $a = $st->fetch();
            if (!$a) throw new \InvalidArgumentException('Agendamento não encontrado.');
            $st = $pdo->prepare('SELECT id,code FROM orders WHERE appointment_id=?'); $st->execute([$appointmentId]);
            if ($existing = $st->fetch()) throw new \RuntimeException('Agendamento já virou a ordem ' . $existing['code'] . '.');
            if ($a['status'] !== 'confirmado') throw new \RuntimeException('Só agendamento confirmado pode ser recebido.');
            if (!$a['vehicle_id']) throw new \RuntimeException('Agendamento sem veículo — cadastra o veículo antes de receber.');
            $code = 'OS-' . strtoupper(bin2hex(random_bytes(3)));
            $pdo->prepare('INSERT INTO orders(code,appointment_id,customer_id,vehicle_id,service_id,mechanic_id,stage,budget_cents,budget_approved,diagnosis) VALUES(?,?,?,?,?,?,?,?,0,?)')
                ->execute([$code,$appointmentId,$a['customer_id'],$a['vehicle_id'],$a['service_id'],$a['mechanic_id'],'recebido',0,'Veículo recebido a partir do agendamento ' . $a['code'] . '.']);
            $orderId = (int)$pdo->lastInsertId();
            $pdo->prepare("UPDATE appointments SET status='recebido',converted_order_id=? WHERE id=?")->execute([$orderId,$appointmentId]);
            $pdo->prepare('INSERT INTO order_events(order_id,title,note,author) VALUES(?,?,?,?)')
                ->execute([$orderId,'Veículo recebido','Check-in a partir do agendamento ' . $a['code'] . '.','Oficina']);
            $pdo->exec('COMMIT');
            ExtrasService::ensureChecklist($orderId, (string)$a['zone']);
            return ['id'=>$orderId,'code'=>$code,'appointment_code'=>$a['code']];
        } catch (\Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
    }
}
