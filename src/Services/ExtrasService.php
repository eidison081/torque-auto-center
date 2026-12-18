<?php
declare(strict_types=1);
namespace Torque\Services;
use Torque\Core\Db;

/** Módulos extras Torque (sem modo TV): diagnóstico, clube, frota, inteligência, teia. */
final class ExtrasService
{
    public static function historyToken(string $code): string { return substr(hash('sha256','torque-history:'.$code),0,16); }

    /** Diagnóstico guiado por sintomas -> causas prováveis ranqueadas. */
    public static function diagnose(array $in): array
    {
        $zone = ($in['zone'] ?? '') === 'moto' ? 'moto' : 'carro';
        $sym = array_values(array_intersect((array)($in['symptoms'] ?? []),
            ['barulho_freio','pedal_mole','vibracao','nao_liga','falhando','superaquece','fumaca','puxa_lado','corrente','luz_painel','ar_fraco','cheiro']));
        if (!$sym) throw new \RuntimeException('Marca pelo menos um sintoma pra eu diagnosticar.');
        $rules = [
            'barulho_freio'=>['Pastilha no fim / disco riscado','alta', $zone==='moto'?'freios-moto':'freios-carro','Chiado metálico ao frear é o aviso sonoro da pastilha. Não adia: disco novo sai mais caro.'],
            'pedal_mole'=>['Fluido de freio vencido ou vazamento','critica',$zone==='moto'?'freios-moto':'freios-carro','Pedal/manete mole é segurança: não roda assim. Guincho ou vem devagar direto pra cá.'],
            'vibracao'=>['Balanceamento, pneu deformado ou coxim','media',$zone==='moto'?'suspensao-moto':'alinhamento-carro','Vibração que cresce com a velocidade aponta roda/pneu; em marcha lenta, coxim do motor.'],
            'nao_liga'=>['Bateria, motor de partida ou chave codificada','alta',$zone==='moto'?'eletrica-moto':'injecao-carro','Teste de bateria e queda de tensão na partida separam os três em minutos.'],
            'falhando'=>['Vela, bico injetor ou sensor','media',$zone==='moto'?'injecao-moto':'injecao-carro','Falha sob carga costuma ser ignição; em marcha lenta, alimentação/sensor. Scanner confirma.'],
            'superaquece'=>['Válvula termostática, ventoinha ou nível baixo','critica',$zone==='moto'?'revisao-moto':'revisao-carro','Temperatura no vermelho: para, desliga e não abre a tampa quente.'],
            'fumaca'=>['Queima de óleo (retentor/anéis) ou mistura rica','alta',$zone==='moto'?'revisao-moto':'injecao-carro','Fumaça azul = óleo; preta = combustível; branca densa = arrefecimento.'],
            'puxa_lado'=>['Alinhamento, pneu ou freio pegando','media',$zone==='moto'?'suspensao-moto':'alinhamento-carro','Se puxa só freando, é freio; andando reto, geometria/pneu.'],
            'corrente'=>['Kit relação gasto ou mal ajustado','media','relacao-moto','Corrente com ponto duro e coroa afiada: troca o conjunto, não só a corrente.'],
            'luz_painel'=>['Falha registrada na injeção/ABS','media',$zone==='moto'?'injecao-moto':'injecao-carro','Luz acesa guarda código de falha — leitura com scanner, sem chute.'],
            'ar_fraco'=>['Gás baixo, filtro de cabine ou vazamento','baixa','ar-carro','Ar que esfria andando e esquenta parado aponta ventoinha/condensador.'],
            'cheiro'=>['Vazamento (combustível/óleo) ou embreagem','alta',$zone==='moto'?'revisao-moto':'revisao-carro','Cheiro de gasolina é parar e olhar: vazamento não espera.'],
        ];
        $sev = ['critica'=>4,'alta'=>3,'media'=>2,'baixa'=>1];
        $causes = [];
        foreach ($sym as $s) { if (!isset($rules[$s])) continue; [$cause,$urg,$slug,$why] = $rules[$s];
            $causes[] = ['symptom'=>$s,'cause'=>$cause,'urgency'=>$urg,'service_slug'=>$slug,'why'=>$why,'score'=>$sev[$urg]]; }
        usort($causes, fn($a,$b)=>$b['score']<=>$a['score']);
        $pdo = Db::pdo();
        foreach ($causes as &$c) { $st=$pdo->prepare('SELECT id,name FROM services WHERE slug=?'); $st->execute([$c['service_slug']]); $s=$st->fetch();
            $c['service_id']=$s?(int)$s['id']:null; $c['service_name']=$s['name']??null; }
        unset($c);
        $top = $causes[0]['urgency'];
        $verdict = $top==='critica' ? 'Não roda assim — traz hoje ou chama guincho.' :
            ($top==='alta' ? 'Agenda nesta semana, antes de virar prejuízo maior.' : 'Dá pra agendar com calma, mas não ignora.');
        $code = 'DIA-' . strtoupper(bin2hex(random_bytes(3)));
        $pdo->prepare('INSERT INTO diagnostic_results(code,zone,symptoms,result_json) VALUES(?,?,?,?)')
            ->execute([$code,$zone,json_encode($sym),json_encode($causes)]);
        return ['code'=>$code,'zone'=>$zone,'causes'=>$causes,'verdict'=>$verdict];
    }

    /** Quiz "que barulho é esse": respostas -> diagnóstico lúdico. */
    public static function noiseQuiz(array $answers): array
    {
        $bank = [
            'chiado'=>['Chiado ao frear','Pastilha no fim da vida','freio'],
            'batida'=>['Batida seca em buraco','Amortecedor/bucha de suspensão','suspensao'],
            'assobio'=>['Assobio que sobe com o giro','Correia ou rolamento','correia'],
            'estalo'=>['Estalo ao virar tudo','Homocinética / caixa de direção','direcao'],
            'ronco'=>['Ronco que cresce com a velocidade','Rolamento de roda','rolamento'],
        ];
        $score = 0; $detail = [];
        foreach ($bank as $key=>[$label,$answer,$tag]) {
            $given = (string)($answers[$key] ?? '');
            $right = $given === $tag; if ($right) $score++;
            $detail[] = ['key'=>$key,'label'=>$label,'answer'=>$answer,'right'=>$right];
        }
        return ['score'=>$score,'total'=>count($bank),'detail'=>$detail,
            'title'=>$score===5?'Ouvido de mecânico chefe':($score>=3?'Já pode ajudar na bancada':'Melhor deixar o ouvido com a gente')];
    }

    /** Preço dinâmico transparente: desconto fora de pico, nunca acima da tabela. */
    public static function dynamicPrice(string $date, string $time): array
    {
        $pdo = Db::pdo();
        $st = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE date=? AND status<>'cancelado'"); $st->execute([$date]);
        $booked = (int)$st->fetchColumn(); $capacity = 16;
        $occupancy = min(1.0, $booked / $capacity);
        $hour = (int)substr($time,0,2);
        $offpeak = in_array($hour,[8,13,14,17],true);
        $discount = $offpeak && $occupancy < 0.6 ? 15 : ($occupancy < 0.3 ? 10 : 0);
        return ['date'=>$date,'time'=>$time,'booked'=>$booked,'capacity'=>$capacity,
            'occupancy_pct'=>(int)round($occupancy*100),'discount_pct'=>$discount,
            'label'=>$discount ? "−{$discount}% fora de pico (agenda {$booked}/{$capacity})" : 'Preço de tabela — horário nobre ou agenda cheia. Nunca cobramos acima da tabela.'];
    }

    /** Clube Torque: pontos por real pago, níveis, indicação anti-reuso. */
    public static function clubForCustomer(int $customerId): array
    {
        $pdo = Db::pdo();
        $st = $pdo->prepare('SELECT COALESCE(SUM(p.amount_cents),0) FROM payments p JOIN orders o ON o.id=p.order_id WHERE o.customer_id=?');
        $st->execute([$customerId]); $paid = (int)$st->fetchColumn();
        $st = $pdo->prepare('SELECT COALESCE(SUM(points),0) FROM club_points WHERE customer_id=?'); $st->execute([$customerId]);
        $bonus = (int)$st->fetchColumn();
        $points = intdiv($paid,100) + $bonus; // 1 ponto por R$1 pago + bônus
        $level = $points >= 3000 ? 'Torque Black' : ($points >= 1500 ? 'Ouro' : ($points >= 500 ? 'Prata' : 'Bronze'));
        $next = $points >= 3000 ? null : ($points >= 1500 ? 3000 : ($points >= 500 ? 1500 : 500));
        $st = $pdo->prepare('SELECT referral_code FROM customers WHERE id=?'); $st->execute([$customerId]);
        return ['points'=>$points,'level'=>$level,'next_at'=>$next,'referral_code'=>$st->fetchColumn() ?: null,
            'credit_cents'=>min(4500, intdiv($points,100)*100)]; // 100 pts = R$1, teto R$45
    }
    public static function applyReferral(string $code, string $phone): array
    {
        $pdo = Db::pdo(); $code = strtoupper(trim($code)); $phone = digits($phone);
        if (strlen($phone) < 10) throw new \RuntimeException('Telefone inválido.');
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            $st = $pdo->prepare('SELECT id,phone FROM customers WHERE referral_code=?'); $st->execute([$code]); $ref = $st->fetch();
            if (!$ref) throw new \RuntimeException('Código de indicação não encontrado.');
            if (digits($ref['phone']) === $phone) throw new \RuntimeException('Não vale indicar a si mesmo.');
            $st = $pdo->prepare('SELECT COUNT(*) FROM referrals WHERE referred_phone=?'); $st->execute([$phone]);
            if ((int)$st->fetchColumn() > 0) throw new \RuntimeException('Esse telefone já usou uma indicação.');
            $pdo->prepare('INSERT INTO referrals(referrer_id,referred_phone,discount_pct) VALUES(?,?,15)')->execute([$ref['id'],$phone]);
            $pdo->prepare('INSERT INTO club_points(customer_id,points,reason) VALUES(?,200,?)')->execute([$ref['id'],'Indicação aceita']);
            $pdo->exec('COMMIT');
            return ['discount_pct'=>15,'referrer_points'=>200];
        } catch (\Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
    }

    public static function addReview(int $orderId, int $stars, string $comment): void
    {
        if ($stars < 1 || $stars > 5) throw new \RuntimeException('Avaliação de 1 a 5 estrelas.');
        $pdo = Db::pdo();
        $st = $pdo->prepare('SELECT mechanic_id,customer_id FROM orders WHERE id=?'); $st->execute([$orderId]); $o = $st->fetch();
        if (!$o) throw new \RuntimeException('Ordem não encontrada.');
        $pdo->prepare('INSERT INTO reviews(order_id,mechanic_id,customer_id,stars,comment) VALUES(?,?,?,?,?) ON CONFLICT(order_id) DO UPDATE SET stars=excluded.stars,comment=excluded.comment')
            ->execute([$orderId,$o['mechanic_id'],$o['customer_id'],$stars,mb_substr(trim($comment),0,500)]);
    }

    public static function kmReminder(int $vehicleId, int $currentKm, int $everyKm, string $phone): array
    {
        if ($currentKm <= 0 || $everyKm < 1000) throw new \RuntimeException('Km inválido.');
        $next = $currentKm + $everyKm;
        Db::pdo()->prepare('INSERT INTO km_reminders(vehicle_id,current_km,every_km,next_km,phone) VALUES(?,?,?,?,?)')
            ->execute([$vehicleId,$currentKm,$everyKm,$next,digits($phone)]);
        return ['next_km'=>$next];
    }

    /** Ranking de mecânicos: entregas, avaliação média, ordens abertas. */
    public static function mechanicRanking(): array
    {
        return Db::pdo()->query(
            "SELECT m.id,m.name,m.role,m.zone,
             (SELECT COUNT(*) FROM orders o WHERE o.mechanic_id=m.id AND o.stage='entregue') delivered,
             (SELECT COUNT(*) FROM orders o WHERE o.mechanic_id=m.id AND o.stage NOT IN('entregue','cancelado')) open_orders,
             (SELECT ROUND(AVG(stars),1) FROM reviews r WHERE r.mechanic_id=m.id) avg_stars,
             (SELECT COUNT(*) FROM reviews r WHERE r.mechanic_id=m.id) reviews
             FROM mechanics m WHERE m.active=1
             ORDER BY delivered DESC, avg_stars DESC")->fetchAll();
    }

    /** Previsão de movimento: média histórica por dia da semana + próximos 7 dias. */
    public static function forecast(): array
    {
        $pdo = Db::pdo(); $tz = new \DateTimeZone('America/Recife');
        $rows = $pdo->query("SELECT date,COUNT(*) c FROM appointments WHERE status<>'cancelado' GROUP BY date")->fetchAll();
        $byDow = [1=>[],2=>[],3=>[],4=>[],5=>[],6=>[]];
        foreach ($rows as $r) { $dow = (int)date('N', strtotime($r['date'])); if (isset($byDow[$dow])) $byDow[$dow][] = (int)$r['c']; }
        $avg = []; foreach ($byDow as $dow=>$vals) $avg[$dow] = $vals ? round(array_sum($vals)/count($vals),1) : 4.0;
        $days = []; $today = new \DateTimeImmutable('today',$tz);
        for ($i=0;$i<7;$i++) { $d=$today->modify("+$i days"); $dow=(int)$d->format('N');
            $st=$pdo->prepare("SELECT COUNT(*) FROM appointments WHERE date=? AND status<>'cancelado'"); $st->execute([$d->format('Y-m-d')]);
            $booked=(int)$st->fetchColumn();
            $days[]=['date'=>$d->format('Y-m-d'),'label'=>['','seg','ter','qua','qui','sex','sáb','dom'][$dow].' '.$d->format('d/m'),
                'expected'=>$dow===7?0:$avg[$dow],'booked'=>$booked,'closed'=>$dow===7]; }
        return $days;
    }

    /** Mapa de calor agenda: ocupação por dia x faixa de horário (próximos 7 dias). */
    public static function heatmap(): array
    {
        $pdo = Db::pdo(); $tz = new \DateTimeZone('America/Recife'); $today = new \DateTimeImmutable('today',$tz);
        $bands = ['08–10'=>[8,10],'10–12'=>[10,12],'13–15'=>[13,15],'15–18'=>[15,18]];
        $out = [];
        for ($i=0;$i<7;$i++) { $d=$today->modify("+$i days"); $row=['label'=>$d->format('d/m'),'cells'=>[]];
            foreach ($bands as $label=>[$h1,$h2]) {
                $st=$pdo->prepare("SELECT COUNT(*) FROM appointments WHERE date=? AND status<>'cancelado' AND CAST(substr(start_time,1,2) AS INTEGER)>=? AND CAST(substr(start_time,1,2) AS INTEGER)<?");
                $st->execute([$d->format('Y-m-d'),$h1,$h2]); $c=(int)$st->fetchColumn();
                $row['cells'][]=['band'=>$label,'count'=>$c,'level'=>$c>=4?'lotado':($c>=2?'movimentado':($c>=1?'tranquilo':'livre'))];
            }
            $out[]=$row; }
        return $out;
    }

    /** Estoque preditivo: consumo médio (saídas) -> dias de cobertura e sugestão. */
    public static function predictiveStock(): array
    {
        $pdo = Db::pdo(); $out = [];
        foreach ($pdo->query('SELECT * FROM parts ORDER BY zone,name')->fetchAll() as $p) {
            $st=$pdo->prepare("SELECT COALESCE(SUM(-qty),0) FROM stock_moves WHERE part_id=? AND qty<0 AND created_at>=date('now','-90 days')");
            $st->execute([$p['id']]); $used=(int)$st->fetchColumn();
            // demanda demonstrativa quando ainda não há histórico de saída
            $monthly = $used > 0 ? round($used/3,1) : max(1, (int)$p['min_stock']);
            $coverDays = $monthly > 0 ? (int)floor(((int)$p['stock']/$monthly)*30) : 999;
            $suggest = max(0, (int)ceil($monthly*1.5) - (int)$p['stock']);
            $out[] = $p + ['monthly_use'=>$monthly,'cover_days'=>$coverDays,'suggest_buy'=>$suggest,
                'risk'=>$coverDays<=7?'critico':($coverDays<=20?'atencao':'ok')];
        }
        usort($out, fn($a,$b)=>$a['cover_days']<=>$b['cover_days']);
        return $out;
    }

    /** Fila de elevadores com posição e espera estimada. */
    public static function liftQueue(): array
    {
        $rows = Db::pdo()->query(
            "SELECT o.code,o.stage,v.brand,v.model,v.zone,m.name mechanic,s.duration_minutes
             FROM orders o JOIN vehicles v ON v.id=o.vehicle_id LEFT JOIN mechanics m ON m.id=o.mechanic_id
             LEFT JOIN services s ON s.id=o.service_id
             WHERE o.stage NOT IN('entregue','cancelado') ORDER BY o.created_at")->fetchAll();
        $eta = 0;
        foreach ($rows as $i=>&$r) { $r['position']=$i+1; $r['eta_min']=$eta; $eta += max(30,(int)($r['duration_minutes']??60)); }
        unset($r);
        return $rows;
    }

    /** Teia de fluxo editável (blocos do assistente). */
    public static function flowBlocks(): array
    { return Db::pdo()->query('SELECT * FROM flow_blocks ORDER BY id')->fetchAll(); }
    public static function saveFlowBlock(int $id, string $message, int $x, int $y): void
    {
        $message = trim($message); if ($message==='') throw new \RuntimeException('Mensagem vazia não salva.');
        $st = Db::pdo()->prepare('UPDATE flow_blocks SET message=?,x=?,y=?,updated_at=CURRENT_TIMESTAMP WHERE id=?');
        $st->execute([mb_substr($message,0,600),max(0,min(1200,$x)),max(0,min(800,$y)),$id]);
        if (!$st->rowCount()) throw new \RuntimeException('Bloco não encontrado.');
    }

    /** Frota de empresas: veículos, vencimentos e alertas. */
    public static function fleet(): array
    {
        $rows = Db::pdo()->query('SELECT * FROM fleet_vehicles ORDER BY company,plate')->fetchAll();
        $today = new \DateTimeImmutable('today', new \DateTimeZone('America/Recife'));
        foreach ($rows as &$r) {
            $due = new \DateTimeImmutable($r['next_service_date']);
            $r['days_left'] = (int)$today->diff($due)->format('%r%a');
            $r['km_left'] = (int)$r['next_service_km'] - (int)$r['km'];
            $r['alert'] = ($r['days_left']<=7 || $r['km_left']<=500) ? 'vencendo' : 'ok';
        }
        unset($r);
        return $rows;
    }
    public static function addFleetVehicle(array $in): void
    {
        $company=trim((string)($in['company']??'')); $plate=strtoupper(trim((string)($in['plate']??'')));
        $model=trim((string)($in['model']??'')); $km=(int)($in['km']??0);
        if ($company===''||$plate===''||$model===''||$km<=0) throw new \RuntimeException('Preenche empresa, placa, modelo e km.');
        $nextKm = $km + 10000;
        $nextDate = (new \DateTimeImmutable('today'))->modify('+6 months')->format('Y-m-d');
        Db::pdo()->prepare('INSERT INTO fleet_vehicles(company,plate,model,zone,km,next_service_km,next_service_date) VALUES(?,?,?,?,?,?,?)')
            ->execute([$company,$plate,$model,(($in['zone']??'')==='moto'?'moto':'carro'),$km,$nextKm,$nextDate]);
    }

    public static function checklistFor(int $orderId): array
    {
        $st = Db::pdo()->prepare('SELECT * FROM checklist_items WHERE order_id=? ORDER BY id'); $st->execute([$orderId]);
        return $st->fetchAll();
    }
    public static function toggleChecklist(int $itemId): void
    {
        $st = Db::pdo()->prepare("UPDATE checklist_items SET status=CASE status WHEN 'ok' THEN 'pendente' ELSE 'ok' END WHERE id=?");
        $st->execute([$itemId]); if (!$st->rowCount()) throw new \RuntimeException('Item não encontrado.');
    }
    public static function warrantyFor(int $orderId): ?array
    {
        $st = Db::pdo()->prepare('SELECT * FROM warranties WHERE order_id=?'); $st->execute([$orderId]);
        return $st->fetch() ?: null;
    }
    public static function signApproval(int $orderId, string $name, string $signatureData): void
    {
        $name = trim($name); if ($name==='') throw new \RuntimeException('Assina com teu nome.');
        if (!str_starts_with($signatureData,'data:image/png;base64,') || strlen($signatureData) > 400000)
            throw new \RuntimeException('Assinatura inválida.');
        Db::pdo()->prepare('INSERT INTO signatures(order_id,name,signature) VALUES(?,?,?) ON CONFLICT(order_id) DO UPDATE SET name=excluded.name,signature=excluded.signature,signed_at=CURRENT_TIMESTAMP')
            ->execute([$orderId,mb_substr($name,0,120),$signatureData]);
    }
    public static function signatureFor(int $orderId): ?array
    {
        $st = Db::pdo()->prepare('SELECT name,signed_at FROM signatures WHERE order_id=?'); $st->execute([$orderId]);
        return $st->fetch() ?: null;
    }
}
