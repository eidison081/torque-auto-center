<?php
declare(strict_types=1);
namespace Torque\Services;
use Torque\Core\Db;

/**
 * Simulador de revisão: o sistema DECIDE o plano a partir de km, idade,
 * uso e sintomas — não é vitrine. Peças conferidas contra o estoque real,
 * tempo somado item a item, faixa estimada demonstrativa e horários reais
 * da agenda (BookingService) para fechar o ciclo simular → agendar.
 */
final class RevisionService
{
    /** Catálogo de manutenção: intervalo km, mão de obra min, faixa cents, peça SKU, serviço. */
    private static function catalog(string $zone): array
    {
        if ($zone === 'moto') return [
            ['key'=>'oleo','name'=>'Óleo do motor + filtro','interval'=>5000,'mins'=>35,'min'=>14000,'max'=>21000,'sku'=>'OLE-M10','service'=>7,'why'=>'Óleo vencido é o que mais mata motor de moto.'],
            ['key'=>'vela','name'=>'Vela de ignição + filtro de ar','interval'=>12000,'mins'=>40,'min'=>9000,'max'=>15000,'sku'=>null,'service'=>7,'why'=>'Falha de partida e consumo alto nascem aqui.'],
            ['key'=>'relacao','name'=>'Kit relação (corrente, coroa, pinhão)','interval'=>20000,'mins'=>60,'min'=>34000,'max'=>46000,'sku'=>'COR-520','service'=>10,'why'=>'Relação gasta arrebenta e trava a roda.'],
            ['key'=>'freio','name'=>'Pastilhas de freio + fluido DOT4','interval'=>15000,'mins'=>50,'min'=>12000,'max'=>19000,'sku'=>'PAS-M07','service'=>9,'why'=>'Freio não avisa duas vezes.'],
            ['key'=>'bengala','name'=>'Retentores e óleo da bengala','interval'=>30000,'mins'=>110,'min'=>22000,'max'=>32000,'sku'=>'RET-041','service'=>12,'why'=>'Bengala vazando joga óleo no disco de freio.'],
            ['key'=>'bateria','name'=>'Teste de bateria e carga','interval'=>24000,'mins'=>20,'min'=>0,'max'=>31000,'sku'=>'BAT-M12','service'=>11,'why'=>'Teste grátis no plano; troca só se reprovar.'],
            ['key'=>'injecao','name'=>'Limpeza de bico + corpo de borboleta','interval'=>30000,'mins'=>80,'min'=>18000,'max'=>26000,'sku'=>null,'service'=>8,'why'=>'Marcha lenta irregular e engasgo em baixa.'],
        ];
        return [
            ['key'=>'oleo','name'=>'Óleo do motor + filtro','interval'=>10000,'mins'=>45,'min'=>26000,'max'=>39000,'sku'=>'FLT-001','service'=>1,'why'=>'Base de qualquer revisão séria.'],
            ['key'=>'freio','name'=>'Pastilhas dianteiras + fluido DOT4','interval'=>30000,'mins'=>80,'min'=>32000,'max'=>48000,'sku'=>'PAS-014','service'=>2,'why'=>'Espessura medida e registrada na ordem.'],
            ['key'=>'velas','name'=>'Velas de ignição + filtro de ar','interval'=>40000,'mins'=>50,'min'=>24000,'max'=>36000,'sku'=>'VEL-009','service'=>1,'why'=>'Consumo e falha de aceleração.'],
            ['key'=>'suspensao','name'=>'Inspeção de suspensão e direção','interval'=>40000,'mins'=>60,'min'=>0,'max'=>62000,'sku'=>'AMT-220','service'=>3,'why'=>'Inspeção no elevador; troca só com sua aprovação.'],
            ['key'=>'ar','name'=>'Ar-condicionado: higienização + filtro de cabine','interval'=>20000,'mins'=>55,'min'=>16000,'max'=>24000,'sku'=>null,'service'=>5,'why'=>'Cheiro ruim e vidro embaçando têm solução.'],
            ['key'=>'bateria','name'=>'Teste de bateria e alternador','interval'=>36000,'mins'=>20,'min'=>0,'max'=>48000,'sku'=>'BAT-060','service'=>4,'why'=>'Teste no plano; troca só se reprovar.'],
            ['key'=>'injecao','name'=>'Diagnóstico eletrônico completo (scanner)','interval'=>50000,'mins'=>70,'min'=>20000,'max'=>30000,'sku'=>null,'service'=>4,'why'=>'Lê falhas gravadas antes de virar defeito.'],
        ];
    }

    private static function symptoms(string $zone): array
    {
        $base = [
            'barulho' => ['label'=>'Barulho estranho ao rodar','add'=> $zone==='moto' ? 'relacao' : 'suspensao'],
            'freio'   => ['label'=>'Freio borrachudo ou rangendo','add'=>'freio'],
            'partida' => ['label'=>'Dificuldade para pegar','add'=>'bateria'],
            'consumo' => ['label'=>'Consumo aumentou','add'=> $zone==='moto' ? 'injecao' : 'velas'],
            'vazamento'=>['label'=>'Vazamento / mancha no chão','add'=> $zone==='moto' ? 'bengala' : 'oleo'],
        ];
        return $base;
    }

    public static function symptomOptions(string $zone): array
    {
        return array_map(fn($s) => $s['label'], self::symptoms($zone));
    }

    /**
     * @param array $in zone, brand, model, year, km, last_km (última revisão), usage, symptoms[]
     * @return array plano completo
     */
    public static function simulate(array $in): array
    {
        $zone = ($in['zone'] ?? '') === 'moto' ? 'moto' : 'carro';
        $km = max(0, min(999999, (int)($in['km'] ?? 0)));
        $last = max(0, min($km, (int)($in['last_km'] ?? 0)));
        $year = (int)($in['year'] ?? 0);
        $usage = in_array($in['usage'] ?? '', ['urbano','estrada','pesado'], true) ? $in['usage'] : 'urbano';
        $symptoms = array_values(array_intersect((array)($in['symptoms'] ?? []), array_keys(self::symptoms($zone))));
        if ($km <= 0) throw new \InvalidArgumentException('Informe a quilometragem atual do veículo.');
        $since = $km - $last;                       // km desde a última revisão
        $factor = $usage === 'pesado' ? 0.7 : ($usage === 'estrada' ? 1.15 : 1.0); // uso pesado encurta intervalo
        $age = $year > 0 ? max(0, (int)date('Y') - $year) : 0;

        $forced = [];
        foreach ($symptoms as $s) $forced[self::symptoms($zone)[$s]['add']] = self::symptoms($zone)[$s]['label'];

        $parts = [];
        foreach (Db::pdo()->query('SELECT sku,name,stock FROM parts')->fetchAll() as $p) $parts[$p['sku']] = $p;

        $items = []; $totalMins = 0; $min = 0; $max = 0;
        foreach (self::catalog($zone) as $c) {
            $interval = (int)round($c['interval'] * $factor);
            $dueIn = $interval - ($since % $interval);          // km até o próximo vencimento
            $overdue = $since >= $interval;                       // já passou do intervalo
            $isForced = isset($forced[$c['key']]);
            if ($isForced || $overdue) $urgency = 'agora';
            elseif ($dueIn <= $interval * 0.25) $urgency = 'proxima';
            else continue; // fora do plano: sistema não empurra serviço
            $stock = $c['sku'] && isset($parts[$c['sku']]) ? (int)$parts[$c['sku']]['stock'] : null;
            $items[] = [
                'key'=>$c['key'],'name'=>$c['name'],'urgency'=>$urgency,'mins'=>$c['mins'],
                'min'=>$c['min'],'max'=>$c['max'],'why'=> $isForced ? 'Sintoma informado: ' . $forced[$c['key']] . '.' : $c['why'],
                'sku'=>$c['sku'],'stock'=>$stock,
                'stock_label'=> $stock === null ? 'sem peça / serviço' : ($stock > 0 ? "em estoque ($stock)" : 'encomendar (1–2 dias)'),
                'service_id'=>$c['service'],
                'due_km'=> $urgency === 'agora' ? $km : $km + $dueIn,
            ];
            if ($urgency === 'agora') { $totalMins += $c['mins']; $min += $c['min']; $max += $c['max']; }
        }
        // inspeção de 40 itens sempre entra no plano "agora"
        $items[] = ['key'=>'inspecao','name'=>'Inspeção completa com foto na ordem','urgency'=>'agora','mins'=>30,
            'min'=>0,'max'=>0,'why'=>'Tu vê o estado real antes de aprovar qualquer troca.','sku'=>null,'stock'=>null,
            'stock_label'=>'incluso no plano','service_id'=> $zone==='moto'?7:1,'due_km'=>$km];
        $totalMins += 30;
        usort($items, fn($a,$b) => [$a['urgency']==='agora'?0:1, $a['due_km']] <=> [$b['urgency']==='agora'?0:1, $b['due_km']]);

        // serviço de agendamento: o item "agora" de maior tempo manda
        $main = null;
        foreach ($items as $it) if ($it['urgency']==='agora' && ($main===null || $it['mins']>$main['mins'])) $main = $it;
        $serviceId = $main['service_id'] ?? ($zone==='moto'?7:1);

        // horários reais nos próximos dias úteis
        $slots = []; $tz = new \DateTimeZone('America/Recife');
        $day = new \DateTimeImmutable('today', $tz);
        for ($i = 0; $i < 10 && count($slots) < 6; $i++) {
            $d = $day->modify("+$i days");
            if ((int)$d->format('N') > 6) continue;
            foreach (BookingService::slots($serviceId, $d->format('Y-m-d')) as $s) {
                $slots[] = ['date'=>$d->format('Y-m-d'),'date_label'=>$d->format('d/m'),'time'=>$s['time'],'mechanic'=>$s['mechanic'],'mechanic_id'=>$s['mechanic_id']];
                if (count($slots) >= 6) break;
            }
        }
        $health = 100;
        foreach ($items as $it) $health -= $it['urgency']==='agora' ? 9 : 3;
        if ($age >= 10) $health -= 8; elseif ($age >= 6) $health -= 4;
        $health = max(35, min(98, $health));

        return [
            'zone'=>$zone,'km'=>$km,'since'=>$since,'usage'=>$usage,'age'=>$age,'health'=>$health,
            'items'=>$items,'total_mins'=>$totalMins,'estimate_min'=>$min,'estimate_max'=>$max,
            'service_id'=>$serviceId,'slots'=>$slots,
            'next_km'=> $km + ($zone==='moto' ? 5000 : 10000),
        ];
    }

    /** Persiste a simulação com código — vira documento, não conversa. */
    public static function save(array $in, array $plan): string
    {
        $code = 'SIM-' . strtoupper(bin2hex(random_bytes(3)));
        Db::pdo()->prepare('INSERT INTO simulations(code,zone,brand,model,year,km,last_km,usage,symptoms,plan_json,estimate_min,estimate_max,total_mins,service_id) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$code,$plan['zone'],trim((string)($in['brand']??'')),trim((string)($in['model']??'')),
                (int)($in['year']??0) ?: null,$plan['km'],max(0,(int)($in['last_km']??0)),$plan['usage'],
                json_encode($in['symptoms'] ?? []),json_encode($plan, JSON_UNESCAPED_UNICODE),
                $plan['estimate_min'],$plan['estimate_max'],$plan['total_mins'],$plan['service_id']]);
        return $code;
    }
}
