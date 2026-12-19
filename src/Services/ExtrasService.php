<?php
declare(strict_types=1);
namespace Torque\Services;
use Torque\Core\Db;
use PDO;

/** Módulos extras Torque (sem modo TV): diagnóstico, clube, frota, inteligência, teia. */
final class ExtrasService
{
    /** Token de histórico: 128 bits aleatórios, só o hash fica legível no banco;
        o texto puro fica cifrado (AES-256-GCM, chave do ambiente) para gerar o QR. */
    private static function tokenKey(): string { return hash('sha256', (string)(torque_config()['app_key'] ?? 'torque'), true); }
    /** Compatibilidade só na demo: QRs cifrados com a chave demo antiga
        continuam legíveis; produção nunca usa chave conhecida. */
    private static function legacyDemoKey(): ?string
    {
        return demo_mode() ? hash('sha256', 'torque-demo-key-troque-em-producao-2026', true) : null;
    }
    public static function issueHistoryToken(int $orderId, bool $rotate = false): string
    {
        $pdo = Db::pdo();
        $st = $pdo->prepare('SELECT history_token_hash,history_token_enc,history_revoked FROM orders WHERE id=?');
        $st->execute([$orderId]); $row = $st->fetch();
        if (!$row) throw new \InvalidArgumentException('Ordem não encontrada.');
        if (!$rotate && !$row['history_revoked'] && $row['history_token_enc']) {
            $raw = base64_decode((string)$row['history_token_enc'], true);
            if ($raw && strlen($raw) > 28) {
                $plain = openssl_decrypt(substr($raw,28), 'aes-256-gcm', self::tokenKey(), OPENSSL_RAW_DATA, substr($raw,0,12), substr($raw,12,16));
                if (!$plain && self::legacyDemoKey())
                    $plain = openssl_decrypt(substr($raw,28), 'aes-256-gcm', self::legacyDemoKey(), OPENSSL_RAW_DATA, substr($raw,0,12), substr($raw,12,16));
                if ($plain) return $plain;
            }
        }
        $token = bin2hex(random_bytes(16));
        $iv = random_bytes(12); $tag = '';
        $cipher = openssl_encrypt($token, 'aes-256-gcm', self::tokenKey(), OPENSSL_RAW_DATA, $iv, $tag);
        $pdo->prepare('UPDATE orders SET history_token_hash=?,history_token_enc=?,history_revoked=0 WHERE id=?')
            ->execute([hash('sha256',$token), base64_encode($iv.$tag.$cipher), $orderId]);
        return $token;
    }
    public static function rotateHistoryToken(int $orderId): string { return self::issueHistoryToken($orderId, true); }
    /** Token vigente sem emitir novo: QR revogado continua revogado ao recarregar
        a página (GET nunca desfaz a revogação; renovar é POST explícito). */
    public static function currentHistoryToken(int $orderId): ?string
    {
        $st = Db::pdo()->prepare('SELECT history_token_enc,history_revoked FROM orders WHERE id=?');
        $st->execute([$orderId]); $row = $st->fetch();
        if (!$row || $row['history_revoked'] || !$row['history_token_enc']) return null;
        $raw = base64_decode((string)$row['history_token_enc'], true);
        if (!$raw || strlen($raw) <= 28) return null;
        $plain = openssl_decrypt(substr($raw,28), 'aes-256-gcm', self::tokenKey(), OPENSSL_RAW_DATA, substr($raw,0,12), substr($raw,12,16));
        if (!$plain && self::legacyDemoKey())
            $plain = openssl_decrypt(substr($raw,28), 'aes-256-gcm', self::legacyDemoKey(), OPENSSL_RAW_DATA, substr($raw,0,12), substr($raw,12,16));
        return $plain ?: null;
    }
    public static function revokeHistoryToken(int $orderId): void
    {
        $st = Db::pdo()->prepare('UPDATE orders SET history_revoked=1,history_token_hash=NULL,history_token_enc=NULL WHERE id=?');
        $st->execute([$orderId]); if (!$st->rowCount()) throw new \InvalidArgumentException('Ordem não encontrada.');
    }
    public static function orderByHistoryToken(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $token)) return null;
        $st = Db::pdo()->prepare('SELECT o.*,v.brand,v.model,v.plate,v.zone FROM orders o JOIN vehicles v ON v.id=o.vehicle_id WHERE o.history_token_hash=? AND o.history_revoked=0');
        $st->execute([hash('sha256',$token)]);
        return $st->fetch() ?: null;
    }
    /** Compat: token atual da ordem pelo código (gera se ainda não houver). */
    public static function historyToken(string $code): string
    {
        $st = Db::pdo()->prepare('SELECT id FROM orders WHERE code=?'); $st->execute([$code]);
        $id = $st->fetchColumn(); if (!$id) throw new \InvalidArgumentException('Ordem não encontrada.');
        return self::issueHistoryToken((int)$id);
    }

    /** Diagnóstico guiado por sintomas -> causas prováveis ranqueadas. */
    public static function diagnose(array $in): array
    {
        $zone = ($in['zone'] ?? '') === 'moto' ? 'moto' : 'carro';
        $sym = array_values(array_intersect((array)($in['symptoms'] ?? []),
            ['barulho_freio','pedal_mole','vibracao','nao_liga','falhando','superaquece','fumaca','puxa_lado','corrente','luz_painel','ar_fraco','cheiro']));
        // sintoma de outra zona não direciona para serviço errado
        if ($zone === 'carro') $sym = array_values(array_diff($sym, ['corrente']));
        else $sym = array_values(array_diff($sym, ['ar_fraco']));
        if (!$sym) throw new \RuntimeException('Marque pelo menos um sintoma da zona do veículo para eu diagnosticar.');
        $rules = [
            'barulho_freio'=>['Pastilha no fim / disco riscado','alta', $zone==='moto'?'freios-moto':'freios-carro','Chiado metálico ao frear é o aviso sonoro da pastilha. Não adia: disco novo sai mais caro.'],
            'pedal_mole'=>['Fluido de freio vencido ou vazamento','critica',$zone==='moto'?'freios-moto':'freios-carro','Pedal/manete mole é segurança: não rode assim. Guincho ou venha devagar direto para cá.'],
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
            ($top==='alta' ? 'Agende nesta semana, antes de virar prejuízo maior.' : 'Dá pra agendar com calma, mas não ignore.');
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
            if ($given === '') throw new \RuntimeException('Responde todas as perguntas do quiz antes de ver o resultado.');
            $right = $given === $tag; if ($right) $score++;
            $detail[] = ['key'=>$key,'label'=>$label,'answer'=>$answer,'right'=>$right];
        }
        return ['score'=>$score,'total'=>count($bank),'detail'=>$detail,
            'title'=>$score===5?'Ouvido de mecânico chefe':($score>=3?'Já pode ajudar na bancada':'Melhor deixar o ouvido com a gente')];
    }

    /** Preço dinâmico transparente: desconto fora de pico, nunca acima da tabela. */
    public static function dynamicPrice(string $date, string $time, int $baseCents = 0): array
    {
        if (!BookingService::validDate($date)) throw new \RuntimeException('Data inválida para preço dinâmico.');
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) throw new \RuntimeException('Horário inválido.');
        $pdo = Db::pdo();
        $st = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE date=? AND status<>'cancelado'"); $st->execute([$date]);
        $booked = (int)$st->fetchColumn(); $capacity = 16;
        $occupancy = min(1.0, $booked / $capacity);
        $hour = (int)substr($time,0,2);
        $offpeak = in_array($hour,[8,13,14,17],true);
        $discount = $offpeak && $occupancy < 0.6 ? 15 : ($occupancy < 0.3 ? 10 : 0);
        return ['date'=>$date,'time'=>$time,'booked'=>$booked,'capacity'=>$capacity,
            'occupancy_pct'=>(int)round($occupancy*100),'discount_pct'=>$discount,
            'base_cents'=>$baseCents,'final_cents'=>$baseCents ? (int)round($baseCents*(100-$discount)/100) : null,
            'label'=>$discount ? "−{$discount}% fora de pico (agenda {$booked}/{$capacity})" . ($baseCents ? ' — aplicado sobre o orçamento aprovado' : ' — percentual demonstrativo até fechar o orçamento') : 'Preço de tabela — horário nobre ou agenda cheia. Nunca cobramos acima da tabela.'];
    }

    /** Clube Torque: pontos por real pago, níveis, indicação anti-reuso. */
    public static function clubForCustomer(int $customerId): array
    {
        $pdo = Db::pdo();
        // Pontos só sobre o líquido (pagamentos − estornos) de ordens não canceladas.
        $st = $pdo->prepare("SELECT COALESCE(SUM(p.amount_cents),0) FROM payments p JOIN orders o ON o.id=p.order_id WHERE o.customer_id=? AND o.stage<>'cancelado'");
        $st->execute([$customerId]); $paidGross = (int)$st->fetchColumn();
        $st = $pdo->prepare("SELECT COALESCE(SUM(r.amount_cents),0) FROM refunds r JOIN orders o ON o.id=r.order_id WHERE o.customer_id=? AND o.stage<>'cancelado'");
        $st->execute([$customerId]); $paid = max(0, $paidGross - (int)$st->fetchColumn());
        $st = $pdo->prepare('SELECT COALESCE(SUM(points),0) FROM club_points WHERE customer_id=?'); $st->execute([$customerId]);
        $bonus = (int)$st->fetchColumn();
        $st = $pdo->prepare('SELECT COALESCE(SUM(points),0) FROM club_redemptions WHERE customer_id=?'); $st->execute([$customerId]);
        $redeemed = (int)$st->fetchColumn();
        $points = max(0, intdiv($paid,100) + $bonus - $redeemed);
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
        $st = $pdo->prepare('SELECT mechanic_id,customer_id,stage FROM orders WHERE id=?'); $st->execute([$orderId]); $o = $st->fetch();
        if (!$o) throw new \RuntimeException('Ordem não encontrada.');
        if ($o['stage'] !== 'entregue') throw new \RuntimeException('Avaliação só depois da entrega do veículo.');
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

    /** Alertas de lembrete por km para o painel (sem fingir envio externo). */
    public static function kmAlerts(): array
    {
        $rows = Db::pdo()->query(
            "SELECT k.*,v.brand,v.model,v.plate,v.km vehicle_km,c.name customer
             FROM km_reminders k JOIN vehicles v ON v.id=k.vehicle_id JOIN customers c ON c.id=v.customer_id
             WHERE k.status='ativo' ORDER BY k.next_km")->fetchAll();
        foreach ($rows as &$r) {
            $left = (int)$r['next_km'] - max((int)$r['current_km'], (int)($r['vehicle_km'] ?? 0));
            $r['km_left'] = $left;
            $r['alert'] = $left <= 0 ? 'vencido' : ($left <= 500 ? 'proximo' : 'ok');
        }
        unset($r);
        return $rows;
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

    /** Fila de elevadores: espera estimada por mecânico (paralelo), fração restante por etapa. */
    public static function liftQueue(): array
    {
        $rows = Db::pdo()->query(
            "SELECT o.code,o.stage,o.mechanic_id,v.brand,v.model,v.zone,m.name mechanic,s.duration_minutes
             FROM orders o JOIN vehicles v ON v.id=o.vehicle_id LEFT JOIN mechanics m ON m.id=o.mechanic_id
             LEFT JOIN services s ON s.id=o.service_id
             WHERE o.stage NOT IN('entregue','cancelado') ORDER BY o.created_at")->fetchAll();
        $remaining = ['recebido'=>1.0,'diagnostico'=>0.85,'aguardando_peca'=>0.6,'em_servico'=>0.4,'pronto'=>0.05];
        $byMechanic = [];
        foreach ($rows as $i=>&$r) {
            $mid = (int)($r['mechanic_id'] ?? 0);
            $r['position'] = $i + 1;
            $r['eta_min'] = (int)round($byMechanic[$mid] ?? 0);
            $r['eta_label'] = 'estimativa';
            $byMechanic[$mid] = ($byMechanic[$mid] ?? 0) + max(15, (int)($r['duration_minutes'] ?? 60)) * ($remaining[$r['stage']] ?? 0.5);
        }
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
            $r['alert'] = ($r['days_left']<0 || $r['km_left']<0) ? 'vencido' : (($r['days_left']<=7 || $r['km_left']<=500) ? 'vencendo' : 'ok');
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

    public static function updateFleetKm(int $id, int $km): void
    {
        if ($km <= 0) throw new \RuntimeException('Km inválido.');
        $st = Db::pdo()->prepare('UPDATE fleet_vehicles SET km=? WHERE id=? AND km<=?'); $st->execute([$km,$id,$km]);
        if (!$st->rowCount()) throw new \RuntimeException('Veículo de frota não encontrado.');
    }
    public static function recordFleetMaintenance(int $id, int $km): array
    {
        if ($km <= 0) throw new \RuntimeException('Km inválido.');
        $nextKm = $km + 10000;
        $nextDate = (new \DateTimeImmutable('today', new \DateTimeZone('America/Recife')))->modify('+6 months')->format('Y-m-d');
        $st = Db::pdo()->prepare('UPDATE fleet_vehicles SET km=?,last_service_km=?,last_service_date=date(\'now\'),next_service_km=?,next_service_date=? WHERE id=? AND km<=?');
        $st->execute([$km,$km,$nextKm,$nextDate,$id,$km]);
        if (!$st->rowCount()) throw new \RuntimeException('Veículo de frota não encontrado.');
        return ['next_service_km'=>$nextKm,'next_service_date'=>$nextDate];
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
    public static function setChecklistItem(int $itemId, string $status, ?string $photo = null): void
    {
        if (!in_array($status, ['ok','pendente','atencao'], true)) throw new \RuntimeException('Status de checklist inválido.');
        if ($photo !== null) {
            $st = Db::pdo()->prepare('UPDATE checklist_items SET status=?,photo=? WHERE id=?'); $st->execute([$status,$photo,$itemId]);
        } else {
            $st = Db::pdo()->prepare('UPDATE checklist_items SET status=? WHERE id=?'); $st->execute([$status,$itemId]);
        }
        if (!$st->rowCount()) throw new \RuntimeException('Item não encontrado.');
    }
    /** Cria checklist de 50 itens apropriado à zona, se ainda não existir. */
    public static function ensureChecklist(int $orderId, string $zone): void
    {
        $pdo = Db::pdo();
        if ((int)$pdo->query('SELECT COUNT(*) FROM checklist_items WHERE order_id=' . $orderId)->fetchColumn() > 0) return;
        $moto = $zone === 'moto';
        $cats = [
            'Motor'=>['Óleo e nível','Filtro de óleo','Filtro de ar','Vela(s)','Correia/corrente de comando','Vazamentos','Arrefecimento','Mangueiras','Coxins','Marcha lenta'],
            'Freios'=>['Pastilhas dianteiras','Pastilhas traseiras','Discos','Fluido DOT','Mangueiras de freio',$moto?'Freio traseiro (pedal)':'Freio de estacionamento','ABS (scanner)',$moto?'Manete e pedal':'Pedal de freio','Pinças','Teste de frenagem'],
            'Suspensão e direção'=>[$moto?'Bengalas e retentores':'Amortecedores',$moto?'Amortecedor traseiro':'Molas','Buchas','Pivôs',$moto?'Caixa de direção (mesa)':'Terminais de direção',$moto?'Guidão e cabos':'Caixa de direção',$moto?'Alinhamento de rodas':'Alinhamento','Balanceamento','Pneus e calibragem','Rolamentos de roda'],
            'Elétrica e injeção'=>['Bateria e carga',$moto?'Estator e regulador':'Alternador','Motor de partida','Sensores (scanner)','Bico(s) injetor(es)','Iluminação','Buzina','Chicote e conectores','Fusíveis','Painel e luzes de aviso'],
            'Carroceria e segurança'=>[$moto?'Quadro e soldas':'Cintos',$moto?'Carenagens e fixações':'Vidros e travas',$moto?'Manetes e pedaleiras':'Limpadores','Faróis e lanternas','Retrovisores',$moto?'Banco e tanque':'Portas e fechaduras',$moto?'Kit de ferramentas':'Estepe e macaco','Triângulo',$moto?'Descanso lateral/central':'Extintor (validade)','Teste final de rua'],
        ];
        $ins = $pdo->prepare('INSERT INTO checklist_items(order_id,category,item,status,photo) VALUES(?,?,?,?,NULL)');
        foreach ($cats as $cat=>$items) foreach ($items as $item) $ins->execute([$orderId,$cat,$item,'pendente']);
    }
    public static function warrantyFor(int $orderId): ?array
    {
        $st = Db::pdo()->prepare("SELECT w.* FROM warranties w JOIN orders o ON o.id=w.order_id WHERE w.order_id=? AND o.stage='entregue'");
        $st->execute([$orderId]);
        return $st->fetch() ?: null;
    }
    /** Garantia nasce na entrega, com início e término registrados. */
    public static function issueWarranty(int $orderId): ?array
    {
        $pdo = Db::pdo();
        $st = $pdo->prepare('SELECT code,stage FROM orders WHERE id=?'); $st->execute([$orderId]); $o = $st->fetch();
        if (!$o || $o['stage'] !== 'entregue') return null;
        $today = new \DateTimeImmutable('today', new \DateTimeZone('America/Recife'));
        $pdo->prepare('INSERT INTO warranties(order_id,code,months,coverage,starts_at,valid_until) VALUES(?,?,?,?,?,?)
            ON CONFLICT(order_id) DO NOTHING')
            ->execute([$orderId,'GAR-'.strtoupper(substr(hash('sha256',$o['code']),0,8)),6,
                'Peças e mão de obra do serviço executado (demonstração fictícia).',
                $today->format('Y-m-d'),$today->modify('+6 months')->format('Y-m-d')]);
        return self::warrantyFor($orderId);
    }
    /** Valida PNG de verdade: base64, assinatura do arquivo, dimensões e tinta. */
    public static function validateSignaturePng(string $data): string
    {
        if (!str_starts_with($data, 'data:image/png;base64,')) throw new \RuntimeException('Assinatura inválida.');
        $b64 = substr($data, strlen('data:image/png;base64,'));
        if (strlen($b64) > 400000) throw new \RuntimeException('Assinatura grande demais.');
        $bin = base64_decode($b64, true);
        if ($bin === false || strlen($bin) < 100) throw new \RuntimeException('Assinatura inválida.');
        $info = getimagesizefromstring($bin);
        if (!$info || $info[2] !== IMAGETYPE_PNG) throw new \RuntimeException('Assinatura não é um PNG válido.');
        [$w,$h] = $info;
        if ($w < 100 || $h < 40 || $w > 2000 || $h > 1000) throw new \RuntimeException('Dimensões da assinatura inválidas.');
        // decodifica IDAT (zlib) e procura pixel não-transparente/não-branco
        $pos = 8; $idat = ''; $bitDepth = 8; $colorType = 6;
        while ($pos + 8 <= strlen($bin)) {
            $len = unpack('N', substr($bin,$pos,4))[1]; $type = substr($bin,$pos+4,4);
            $chunk = substr($bin,$pos+8,$len);
            if ($type === 'IHDR') { $bitDepth = ord($chunk[8]); $colorType = ord($chunk[9]); }
            if ($type === 'IDAT') $idat .= $chunk;
            if ($type === 'IEND') break;
            $pos += 12 + $len;
        }
        $raw = $idat !== '' ? gzuncompress($idat) : false;
        if ($raw === false) throw new \RuntimeException('Assinatura corrompida.');
        $channels = [0=>1,2=>3,3=>1,4=>2,6=>4][$colorType] ?? 4;
        $bpp = max(1, (int)($channels * $bitDepth / 8));
        $stride = (int)ceil($w * $channels * $bitDepth / 8);
        $ink = 0; $prev = array_fill(0,$stride,0); $off = 0;
        for ($y = 0; $y < $h && $off < strlen($raw); $y++) {
            $filter = ord($raw[$off]); $line = [];
            for ($x = 0; $x < $stride; $x++) {
                $val = ord($raw[$off+1+$x] ?? "\0");
                $a = $x >= $bpp ? $line[$x-$bpp] : 0; $b = $prev[$x]; $c = $x >= $bpp ? $prev[$x-$bpp] : 0;
                $line[$x] = match($filter) { 0=>$val, 1=>($val+$a)&255, 2=>($val+$b)&255,
                    3=>($val+intdiv($a+$b,2))&255,
                    4=>($val + (function($a,$b,$c){$p=$a+$b-$c;$pa=abs($p-$a);$pb=abs($p-$b);$pc=abs($p-$c);return $pa<=$pb&&$pa<=$pc?$a:($pb<=$pc?$b:$c);})($a,$b,$c))&255,
                    default=>throw new \RuntimeException('Assinatura corrompida.') };
            }
            for ($x = 0; $x + $bpp <= $stride; $x += $bpp) {
                $alpha = $channels === 4 ? $line[$x+3] : 255;
                $dark = $line[$x] < 200 || ($channels >= 3 && ($line[$x+1] < 200 || $line[$x+2] < 200));
                if ($alpha > 20 && $dark) $ink++;
            }
            $prev = $line; $off += 1 + $stride;
        }
        if ($ink < 50) throw new \RuntimeException('Assinatura vazia — desenhe no quadro antes de aprovar.');
        return $bin;
    }

    /** Validação comum dos dois aceites: ordem existe, não cancelada, orçamento fechado. */
    private static function orderForApproval(PDO $pdo, int $orderId): array
    {
        $st = $pdo->prepare('SELECT * FROM orders WHERE id=?'); $st->execute([$orderId]); $order = $st->fetch();
        if (!$order) throw new \RuntimeException('Ordem não encontrada.');
        if ($order['stage'] === 'cancelado') throw new \RuntimeException('Ordem cancelada não aprova orçamento.');
        if ((int)$order['budget_cents'] <= 0) throw new \RuntimeException('Orçamento ainda não fechado — nada para aprovar.');
        return $order;
    }

    /** Aprovação eletrônica por clique: confirmação expressa do valor exato,
        registrada com método/data/hora/hash do IP. Não é assinatura manuscrita. */
    public static function approveByClick(int $orderId, string $name): void
    {
        $name = trim($name); if ($name === '') throw new \RuntimeException('Aprovação sem identificação do cliente.');
        $pdo = Db::pdo(); $pdo->exec('BEGIN IMMEDIATE');
        try {
            $order = self::orderForApproval($pdo, $orderId);
            FinanceService::invalidateApprovals($pdo, $orderId, 'Substituída por novo aceite.');
            $pdo->prepare("INSERT INTO budget_approvals(order_id,method,name,budget_cents,signature,ip_hash) VALUES(?,'clique',?,?,NULL,?)")
                ->execute([$orderId, mb_substr($name,0,120), (int)$order['budget_cents'], hash('sha256', client_ip())]);
            $pdo->prepare('UPDATE orders SET budget_approved=1,updated_at=CURRENT_TIMESTAMP WHERE id=?')->execute([$orderId]);
            $pdo->exec('COMMIT');
        } catch (\Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
    }

    /** Aceite com assinatura desenhada: PNG validado de verdade, valor exato,
        método identificado, sem alegar certificação digital. Atômico. */
    public static function signApproval(int $orderId, string $name, string $signatureData): void
    {
        $name = trim($name); if ($name === '') throw new \RuntimeException('Assine com seu nome.');
        self::validateSignaturePng($signatureData);
        $pdo = Db::pdo(); $pdo->exec('BEGIN IMMEDIATE');
        try {
            $order = self::orderForApproval($pdo, $orderId);
            FinanceService::invalidateApprovals($pdo, $orderId, 'Substituída por novo aceite.');
            $pdo->prepare("INSERT INTO budget_approvals(order_id,method,name,budget_cents,signature,ip_hash) VALUES(?,'assinatura_desenhada',?,?,?,?)")
                ->execute([$orderId, mb_substr($name,0,120), (int)$order['budget_cents'], $signatureData, hash('sha256', client_ip())]);
            $pdo->prepare("INSERT INTO signatures(order_id,name,signature,budget_cents,ip_hash,method,status) VALUES(?,?,?,?,?,'assinatura_desenhada','valida')
                ON CONFLICT(order_id) DO UPDATE SET name=excluded.name,signature=excluded.signature,budget_cents=excluded.budget_cents,ip_hash=excluded.ip_hash,method='assinatura_desenhada',status='valida',signed_at=CURRENT_TIMESTAMP")
                ->execute([$orderId,mb_substr($name,0,120),$signatureData,(int)$order['budget_cents'],hash('sha256',client_ip())]);
            $pdo->prepare('UPDATE orders SET budget_approved=1,updated_at=CURRENT_TIMESTAMP WHERE id=?')->execute([$orderId]);
            $pdo->exec('COMMIT');
        } catch (\Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
    }

    /** Aplica benefícios reais ao orçamento: indicação 15% + crédito do clube + dinâmico. */
    public static function applyBenefits(int $orderId, ?string $date = null, ?string $time = null): array
    {
        $pdo = Db::pdo(); $pdo->exec('BEGIN IMMEDIATE');
        try {
            $st = $pdo->prepare('SELECT o.*,c.phone FROM orders o JOIN customers c ON c.id=o.customer_id WHERE o.id=?');
            $st->execute([$orderId]); $order = $st->fetch();
            if (!$order) throw new \RuntimeException('Ordem não encontrada.');
            if ($order['stage'] === 'cancelado') throw new \RuntimeException('Ordem cancelada sem benefícios.');
            if ((int)$order['budget_cents'] <= 0) throw new \RuntimeException('Fecha o orçamento antes dos benefícios.');
            if (!empty($order['benefits_applied'])) throw new \RuntimeException('Benefícios já aplicados nesta ordem.');
            $gross = (int)$order['budget_cents']; $discount = 0; $detail = [];
            $st = $pdo->prepare("SELECT * FROM referrals WHERE referred_phone=? AND status='pendente'");
            $st->execute([digits((string)$order['phone'])]); $ref = $st->fetch();
            if ($ref) {
                $d = (int)floor($gross * (int)$ref['discount_pct'] / 100);
                $discount += $d; $detail[] = "indicação −{$ref['discount_pct']}%";
                $pdo->prepare("UPDATE referrals SET status='usada',applied_order_id=?,used_at=CURRENT_TIMESTAMP WHERE id=?")
                    ->execute([$orderId,$ref['id']]);
                $pdo->prepare('INSERT INTO benefit_ledger(order_id,customer_id,kind,amount_cents,detail) VALUES(?,?,?,?,?)')
                    ->execute([$orderId,$order['customer_id'],'indicacao',$d,'Desconto de indicação aplicado']);
            }
            if ($date && $time) {
                $dyn = self::dynamicPrice($date, $time, $gross - $discount);
                if ($dyn['discount_pct'] > 0) {
                    $d = (int)floor(($gross - $discount) * $dyn['discount_pct'] / 100);
                    $discount += $d; $detail[] = "fora de pico −{$dyn['discount_pct']}%";
                    $pdo->prepare('INSERT INTO benefit_ledger(order_id,customer_id,kind,amount_cents,detail) VALUES(?,?,?,?,?)')
                        ->execute([$orderId,$order['customer_id'],'preco_dinamico',$d,$dyn['label']]);
                }
            }
            $club = self::clubForCustomer((int)$order['customer_id']);
            $credit = min((int)$club['credit_cents'], max(0, $gross - $discount - FinanceService::netPaidForOrder($orderId)));
            $pointsUsed = 0;
            if ($credit > 0) {
                $pointsUsed = intdiv($credit, 100) * 100;
                $credit = intdiv($pointsUsed, 100) * 100;
                if ($credit > 0) {
                    $pdo->prepare('INSERT INTO club_redemptions(customer_id,order_id,points,credit_cents) VALUES(?,?,?,?)')
                        ->execute([$order['customer_id'],$orderId,$pointsUsed,$credit]);
                    $pdo->prepare('INSERT INTO benefit_ledger(order_id,customer_id,kind,amount_cents,detail) VALUES(?,?,?,?,?)')
                        ->execute([$orderId,$order['customer_id'],'clube_credito',$credit,"Resgate de $pointsUsed pontos"]);
                    $detail[] = 'crédito do clube ' . money($credit);
                }
            }
            if ($discount + $credit <= 0) { $pdo->exec('ROLLBACK');
                return ['gross_cents'=>$gross,'discount_cents'=>0,'credit_cents'=>0,'final_cents'=>$gross,'detail'=>[]]; }
            $final = $gross - $discount - $credit;
            if ($final < FinanceService::netPaidForOrder($orderId))
                throw new \RuntimeException('Benefícios deixariam o orçamento abaixo do já pago.');
            if ((int)$order['budget_approved'] === 1 && $final !== $gross)
                FinanceService::invalidateApprovals($pdo, $orderId, 'Benefícios alteraram o valor após o aceite; novo aceite necessário.');
            $pdo->prepare('UPDATE orders SET budget_cents=?,discount_cents=?,credit_cents=?,benefits_applied=1,budget_approved=?,updated_at=CURRENT_TIMESTAMP WHERE id=?')
                ->execute([$final,$discount,$credit,((int)$order['budget_approved'] === 1 && $final !== $gross) ? 0 : (int)$order['budget_approved'],$orderId]);
            if ($discount + $credit > 0)
                $pdo->prepare('INSERT INTO order_items(order_id,description,qty,amount_cents) VALUES(?,?,1,?)')
                    ->execute([$orderId,'Benefícios aplicados (' . implode(', ', $detail) . ')',-($discount+$credit)]);
            $pdo->exec('COMMIT');
            return ['gross_cents'=>$gross,'discount_cents'=>$discount,'credit_cents'=>$credit,'final_cents'=>$final,'detail'=>$detail];
        } catch (\Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
    }

    /** Aceite válido vigente (qualquer método) somente se o valor aceito é
        exatamente o orçamento atual aprovado. Aceite antigo não reaparece. */
    public static function approvalFor(int $orderId): ?array
    {
        $st = Db::pdo()->prepare(
            "SELECT a.method,a.name,a.budget_cents,a.created_at signed_at
             FROM budget_approvals a JOIN orders o ON o.id=a.order_id
             WHERE a.order_id=? AND a.status='valida' AND o.budget_approved=1
               AND a.budget_cents=o.budget_cents
             ORDER BY a.id DESC LIMIT 1");
        $st->execute([$orderId]);
        return $st->fetch() ?: null;
    }
    public static function signatureFor(int $orderId): ?array
    {
        $a = self::approvalFor($orderId);
        return ($a && $a['method'] === 'assinatura_desenhada') ? $a : null;
    }
}
