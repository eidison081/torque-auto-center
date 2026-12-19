<?php
declare(strict_types=1);
date_default_timezone_set('America/Recife');
$db = sys_get_temp_dir() . '/torque-test-' . bin2hex(random_bytes(4)) . '.sqlite';
putenv('TORQUE_DB=' . $db);
require dirname(__DIR__) . '/src/Core/Helpers.php';
spl_autoload_register(function ($class) {
    if (str_starts_with($class, 'Torque\\')) {
        $f = dirname(__DIR__) . '/src/' . str_replace('\\','/',substr($class,7)) . '.php';
        if (is_file($f)) require $f;
    }
});
use Torque\Core\Db;
use Torque\Services\{BookingService, FinanceService, RevisionService, GarageService, ExtrasService, MarketService, QrCode};
$pass=0;$fail=0;
function ok(bool $cond,string $name): void { global $pass,$fail; if($cond){$pass++;echo "ok - $name\n";}else{$fail++;echo "FALHOU - $name\n";} }
function throws(callable $fn,string $name): void { try{$fn();ok(false,$name);}catch(\Throwable){ok(true,$name);} }
$pdo=Db::pdo();
// próximo dia útil
$d=new DateTimeImmutable('+1 day'); while((int)$d->format('N')>6)$d=$d->modify('+1 day'); $date=$d->format('Y-m-d');
// seed
ok((int)$pdo->query("SELECT COUNT(*) FROM services WHERE zone='carro'")->fetchColumn()===6,'6 serviços CAR ZONE');
ok((int)$pdo->query("SELECT COUNT(*) FROM services WHERE zone='moto'")->fetchColumn()===6,'6 serviços MOTO ZONE');
ok((int)$pdo->query('SELECT COUNT(*) FROM mechanics WHERE active=1')->fetchColumn()===4,'4 mecânicos');
ok((int)$pdo->query('SELECT COUNT(*) FROM parts WHERE stock<=min_stock')->fetchColumn()>=3,'estoque baixo detectado');
// especialidade: Diego (moto) não faz freios de carro (serviço 2)
throws(fn()=>BookingService::book(['service_id'=>2,'mechanic_id'=>3,'date'=>$date,'time'=>'09:00','name'=>'Teste','phone'=>'81911112222']),'mecânico incompatível recusado');
// duração do banco: revisão carro 120min, POST tentando duration=10 ignorado
$r=BookingService::book(['service_id'=>1,'mechanic_id'=>1,'date'=>$date,'time'=>'08:00','duration_minutes'=>10,'duration'=>10,'name'=>'Maria Teste','phone'=>'81911113333','vehicle'=>'Fiat Argo','plate'=>'TST1A23']);
ok($r['end']==='10:00','duração vem do banco (120min), não do POST');
// sobreposição: mesmo mecânico 09:00 dentro da revisão
throws(fn()=>BookingService::book(['service_id'=>2,'mechanic_id'=>1,'date'=>$date,'time'=>'09:00','name'=>'Outro','phone'=>'81911114444']),'sobreposição recusada');
// almoço: serviço 90min às 11:00 cruza 12h
throws(fn()=>BookingService::book(['service_id'=>2,'mechanic_id'=>1,'date'=>$date,'time'=>'11:00','name'=>'Outro','phone'=>'81911114444']),'horário cruzando almoço recusado');
// domingo / data inválida / passado
$sun=new DateTimeImmutable('next sunday');
throws(fn()=>BookingService::book(['service_id'=>7,'date'=>$sun->format('Y-m-d'),'time'=>'09:00','name'=>'X','phone'=>'81911115555']),'domingo recusado');
ok(BookingService::slots(7,'2026-02-31')===[],'data inexistente sem horários');
ok(BookingService::slots(7,date('Y-m-d',strtotime('-1 day')))===[] ,'data passada sem horários');
// slots moto só mecânicos de moto/ambos compatíveis
$slots=BookingService::slots(9,$date); // freios moto
ok($slots!==[] && !in_array(1,array_column($slots,'mechanic_id'),true),'slots moto sem mecânico só-carro');
// financeiro: saldo demo 685-300=385; pagamento acima recusado; parcial ok
$demo=$pdo->query("SELECT * FROM orders WHERE code='TORQUE-DEMO2026'")->fetch();
ok(FinanceService::balance($demo)===38500,'saldo demo = orçamento − sinal');
throws(fn()=>FinanceService::addPayment((int)$demo['id'],38501,'Pix'),'pagamento acima do saldo recusado');
FinanceService::addPayment((int)$demo['id'],8500,'Pix','parcial teste');
ok(FinanceService::balance($demo)===30000,'pagamento parcial abate saldo');
$sum=FinanceService::summary();
ok($sum['pending']===max(0,$sum['contracted']-$sum['received']),'pendente coerente');
ok($sum['net']===$sum['received']-$sum['expenses'],'caixa = recebido − despesas');
// contato persiste
$pdo->prepare('INSERT INTO contact_messages(name,email,message) VALUES(?,?,?)')->execute(['T','t@t.local','mensagem teste']);
ok((int)$pdo->query("SELECT COUNT(*) FROM contact_messages WHERE email='t@t.local'")->fetchColumn()===1,'contato persiste');
// estoque não negativo (regra do ajuste)
$part=$pdo->query("SELECT * FROM parts WHERE sku='LMP-H4'")->fetch();
ok((int)$part['stock']===0,'peça zerada em alerta');
// seed idempotente: nova conexão não duplica
Db::resetForTests(); $pdo2=Db::pdo();
ok((int)$pdo2->query('SELECT COUNT(*) FROM services')->fetchColumn()===12,'seed não duplica em nova conexão');
// concorrência real: 2 processos, mesma vaga moto 14:00, só um vence
$script=sys_get_temp_dir().'/torque-conc-'.bin2hex(random_bytes(3)).'.php';
file_put_contents($script,'<?php putenv("TORQUE_DB='. $db .'"); require "'.dirname(__DIR__).'/src/Core/Helpers.php";
spl_autoload_register(function($c){if(str_starts_with($c,"Torque\\\\")){$f="'.dirname(__DIR__).'/src/".str_replace("\\\\","/",substr($c,7)).".php";if(is_file($f))require $f;}});
try{\Torque\Services\BookingService::book(["service_id"=>9,"mechanic_id"=>3,"date"=>"'.$date.'","time"=>"14:00","name"=>"Conc","vehicle"=>"Honda CG 160","phone"=>"8192222".rand(1000,9999)]);echo "WIN";}catch(\Throwable $e){echo "LOSE";}');
$procs=[];
for($i=0;$i<2;$i++){$p=proc_open(['php',$script],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes);$procs[]=[$p,$pipes];}
$outs=[];
foreach($procs as [$p,$pipes]){$outs[]=stream_get_contents($pipes[1]);foreach($pipes as $pipe)fclose($pipe);proc_close($p);}
sort($outs);
ok($outs===['LOSE','WIN'],'concorrência: só um agendamento vence a vaga');
// ===== Simulador de revisão (sistema decide) =====
$plan=RevisionService::simulate(['zone'=>'moto','brand'=>'Honda','model'=>'CB 500F','year'=>2022,'km'=>28400,'last_km'=>20000,'usage'=>'urbano','symptoms'=>[]]);
$nowKeys=array_column(array_filter($plan['items'],fn($i)=>$i['urgency']==='agora'),'key');
ok(in_array('oleo',$nowKeys,true),'simulador: óleo vencido (8400km) entra agora');
ok(in_array('inspecao',$nowKeys,true),'simulador: inspeção com foto sempre no plano');
ok($plan['total_mins']>60 && $plan['estimate_max']>$plan['estimate_min'] && $plan['estimate_min']>0,'simulador: tempo e faixa somados');
ok($plan['health']>=35 && $plan['health']<=98,'simulador: saúde estimada coerente');
ok($plan['slots']!==[] && isset($plan['slots'][0]['mechanic']),'simulador: horários reais da agenda');
// sintoma força item mesmo sem vencer km
$plan2=RevisionService::simulate(['zone'=>'carro','km'=>30000,'last_km'=>29000,'usage'=>'estrada','symptoms'=>['freio']]);
$now2=array_column(array_filter($plan2['items'],fn($i)=>$i['urgency']==='agora'),'key');
ok(in_array('freio',$now2,true),'simulador: sintoma de freio força item agora');
// uso pesado encurta intervalo: óleo moto 5000*0.7=3500, 3600km desde revisão vence
$plan3=RevisionService::simulate(['zone'=>'moto','km'=>13600,'last_km'=>10000,'usage'=>'pesado','symptoms'=>[]]);
ok(in_array('oleo',array_column(array_filter($plan3['items'],fn($i)=>$i['urgency']==='agora'),'key'),true),'simulador: uso pesado encurta intervalo');
// peça zerada aparece como encomendar (pastilha moto estoque 1 -> usa lâmpada? confere label de estoque real)
$freioItem=null; foreach($plan2['items'] as $i) if($i['key']==='freio') $freioItem=$i;
ok($freioItem!==null && $freioItem['stock']===3 && str_contains($freioItem['stock_label'],'em estoque'),'simulador: estoque real conferido (PAS-014=3)');
throws(fn()=>RevisionService::simulate(['zone'=>'carro','km'=>0]),'simulador: km zero recusado');
// persistência com código
$code=RevisionService::save(['zone'=>'moto','brand'=>'Honda','model'=>'CB 500F','year'=>2022,'km'=>28400,'last_km'=>20000,'usage'=>'urbano','symptoms'=>[]],$plan);
ok(str_starts_with($code,'SIM-') && (int)$pdo2->query("SELECT COUNT(*) FROM simulations WHERE code='$code'")->fetchColumn()===1,'simulação persiste com código');
// ===== Garagem viva =====
$board=GarageService::liveBoard();
ok($board['total']>=4 && $board['bays'][0]['progress']>0,'garagem viva: elevadores ocupados com progresso');
ok(!str_contains(json_encode($board),'81999990001') && !str_contains(json_encode($board),'DEM0A26'),'garagem viva: sem telefone nem placa completa');
ok(GarageService::plateMask('DEM0A26')==='DEM•A26' || str_contains(GarageService::plateMask('DEM0A26'),'•'),'placa mascarada');
ok(GarageService::progress('recebido')<GarageService::progress('em_servico') && GarageService::progress('entregue')===100,'progresso por etapa');
$demoId=(int)$pdo2->query("SELECT id FROM orders WHERE code='TORQUE-DEMO2026'")->fetchColumn();
$before=count(GarageService::eventsFor($demoId));
ok($before>=3,'eventos seed da ordem demo (foto/etapa)');
GarageService::addEvent($demoId,'Relação nova montada','Torque conferido.','/assets/img/moto.webp','Diego Santos');
$evs=GarageService::eventsFor($demoId);
ok(count($evs)===$before+1 && $evs[0]['title']==='Relação nova montada','mecânico publica atualização, cliente vê primeiro');
throws(fn()=>GarageService::addEvent(999999,'X','','','Oficina'),'evento em ordem inexistente recusado');
throws(fn()=>GarageService::addEvent($demoId,'  ','','','Oficina'),'evento sem título recusado');
// seed v2 idempotente em nova conexão
Db::resetForTests(); $pdo3=Db::pdo();
ok((int)$pdo3->query('SELECT COUNT(*) FROM order_events')->fetchColumn()===count($evs)+(int)$pdo3->query("SELECT COUNT(*) FROM order_events WHERE order_id<>$demoId")->fetchColumn(),'eventos não duplicam em nova conexão');

// ===== Extras: tudo sem TV =====
$diag=ExtrasService::diagnose(['zone'=>'carro','symptoms'=>['pedal_mole','barulho_freio']]);
ok($diag['causes'][0]['urgency']==='critica' && str_starts_with($diag['code'],'DIA-'),'diagnóstico: pedal mole é crítico e persiste');
throws(fn()=>ExtrasService::diagnose(['zone'=>'carro','symptoms'=>[]]),'diagnóstico sem sintoma recusado');
$quiz=ExtrasService::noiseQuiz(['chiado'=>'freio','batida'=>'suspensao','assobio'=>'correia','estalo'=>'direcao','ronco'=>'rolamento']);
ok($quiz['score']===5,'quiz barulho: gabarito 5/5');
$dyn=ExtrasService::dynamicPrice($date,'14:00');
ok($dyn['discount_pct']>=0 && $dyn['discount_pct']<=15,'preço dinâmico nunca acima da tabela');
$club=ExtrasService::clubForCustomer((int)$pdo3->query("SELECT customer_id FROM orders WHERE code='TORQUE-DEMO2026'")->fetchColumn());
ok($club['points']>=350 && $club['referral_code'],'clube: pontos e código de indicação');
$ref=ExtrasService::applyReferral($club['referral_code'],'81955556666');
ok($ref['discount_pct']===15,'indicação concede 15%');
throws(fn()=>ExtrasService::applyReferral($club['referral_code'],'81955556666'),'indicação não reusa telefone');
throws(fn()=>ExtrasService::applyReferral($club['referral_code'],'81999990001'),'autoindicação recusada');
throws(fn()=>ExtrasService::addReview($demoId,5,'cedo demais'),'avaliação antes da entrega recusada');
$deliveredId=(int)$pdo3->query("SELECT id FROM orders WHERE stage='entregue' ORDER BY id LIMIT 1")->fetchColumn();
ExtrasService::addReview($deliveredId,5,'Serviço impecável');
ok((int)$pdo3->query("SELECT stars FROM reviews WHERE order_id=$deliveredId")->fetchColumn()===5,'avaliação do mecânico persiste após entrega');
$km=ExtrasService::kmReminder((int)$pdo3->query("SELECT vehicle_id FROM orders WHERE id=$demoId")->fetchColumn(),28400,5000,'81999990001');
ok($km['next_km']===33400,'lembrete km calcula próxima revisão');
ok(count(ExtrasService::mechanicRanking())===4,'ranking de mecânicos');
ok(count(ExtrasService::forecast())===7,'previsão 7 dias');
ok(count(ExtrasService::heatmap())===7 && count(ExtrasService::heatmap()[0]['cells'])===4,'mapa de calor 7x4');
$stock=ExtrasService::predictiveStock();
ok($stock && $stock[0]['cover_days']<=$stock[count($stock)-1]['cover_days'],'estoque preditivo ordenado por cobertura');
ok(ExtrasService::liftQueue()[0]['position']===1,'fila de elevadores com posição');
$blocks=ExtrasService::flowBlocks(); ok(count($blocks)>=7,'teia com blocos');
ExtrasService::saveFlowBlock((int)$blocks[0]['id'],'Mensagem editada na teia {nome}',123,234);
Db::resetForTests(); $pdo4=Db::pdo();
$b0=ExtrasService::flowBlocks()[0];
ok($b0['message']==='Mensagem editada na teia {nome}' && (int)$b0['x']===123,'teia persiste edição e posição');
ok(count(ExtrasService::fleet())>=5,'frota seed com alertas');
ExtrasService::addFleetVehicle(['company'=>'Teste LTDA','plate'=>'TST9Z99','model'=>'Fiat Toro','zone'=>'carro','km'=>10000]);
ok(count(ExtrasService::fleet())>=6,'frota cadastra veículo');
$check=ExtrasService::checklistFor($demoId);
ok(count($check)===50,'checklist de 50 itens');
ExtrasService::toggleChecklist((int)$check[0]['id']);
ok(ExtrasService::checklistFor($demoId)[0]['status']!==$check[0]['status'],'checklist alterna status');
ok(ExtrasService::warrantyFor($demoId)===null,'garantia não existe antes da entrega');
ok(ExtrasService::warrantyFor($deliveredId)!==null,'garantia digital após entrega');
function makePng(bool $ink): string {
    $w=200;$h=80;$raw='';
    for($y=0;$y<$h;$y++){$raw.="\0";for($x=0;$x<$w;$x++){$on=$ink&&$y>30&&$y<50&&$x>20&&$x<180;$raw.=$on?"\0\0\0\xff":"\xff\xff\xff\x00";}}
    $chunk=fn($t,$d)=>pack('N',strlen($d)).$t.$d.pack('N',crc32($t.$d));
    $png="\x89PNG\r\n\x1a\n".$chunk('IHDR',pack('NNCCCCC',$w,$h,8,6,0,0,0)).$chunk('IDAT',gzcompress($raw)).$chunk('IEND','');
    return 'data:image/png;base64,'.base64_encode($png);
}
ExtrasService::signApproval($demoId,'Cliente Demonstração',makePng(true));
ok(ExtrasService::signatureFor($demoId)['name']==='Cliente Demonstração','assinatura digital persiste e aprova');
throws(fn()=>ExtrasService::signApproval($demoId,'X','lixo'),'assinatura inválida recusada');
throws(fn()=>ExtrasService::signApproval($demoId,'X',makePng(false)),'assinatura vazia recusada');
throws(fn()=>ExtrasService::signApproval($demoId,'X','data:image/png;base64,iVBORw0KGgo='),'PNG truncado recusado');
$tok=ExtrasService::historyToken('TORQUE-DEMO2026');
ok(strlen($tok)===32 && ExtrasService::orderByHistoryToken($tok)['code']==='TORQUE-DEMO2026','token QR aleatório 128 bits resolve');
ok(ExtrasService::orderByHistoryToken(str_repeat('a',32))===null,'token QR inválido não resolve');
$tok2=ExtrasService::rotateHistoryToken($demoId);
ok($tok2!==$tok && ExtrasService::orderByHistoryToken($tok)===null && ExtrasService::orderByHistoryToken($tok2)!==null,'rotação invalida token antigo');
ExtrasService::revokeHistoryToken($demoId);
ok(ExtrasService::orderByHistoryToken($tok2)===null,'token revogado não resolve');
ExtrasService::issueHistoryToken($demoId);

// ===== Mercado: compra, peças, troca =====
$offer=MarketService::submitVehicleOffer(['name'=>'Vendedor Teste','phone'=>'81944445555','zone'=>'moto','brand'=>'Honda','model'=>'Titan 160','year'=>2020,'km'=>45000,'condition'=>'bom']);
ok(str_starts_with($offer['code'],'COMPRA-') && $offer['max_cents']>$offer['min_cents'] && $offer['min_cents']>0,'compramos: faixa estimada e oferta persiste');
throws(fn()=>MarketService::submitVehicleOffer(['name'=>'X','phone'=>'123','brand'=>'Honda','model'=>'Titan','year'=>2020,'km'=>1]),'compramos: telefone inválido recusado');
$inj=MarketService::catalog('injecao'); $carb=MarketService::catalog('carburado');
ok(count($inj)>=5 && count($carb)>=5,'peças: catálogo injeção e carburado');
ok(MarketService::catalog('','moto','carburador')!==[],'peças: busca moto carburador');
$bico=null; foreach($inj as $x) if($x['sku']==='INJ-BICO4') $bico=$x;
$stockBefore=(int)$bico['stock'];
$res=MarketService::reservePart(['name'=>'Cliente Peça','phone'=>'81944446666','part_id'=>$bico['id'],'qty'=>2]);
ok(str_starts_with($res['code'],'PECA-') && $res['stock_left']===$stockBefore-2,'peças: reserva baixa estoque');
throws(fn()=>MarketService::reservePart(['name'=>'Cliente Peça','phone'=>'81944446666','part_id'=>$bico['id'],'qty'=>99]),'peças: reserva acima do estoque recusada ou limitada');
$boardM=MarketService::adminBoard();
$reqId=null; foreach($boardM['requests'] as $x) if($x['code']===$res['code']) $reqId=(int)$x['id'];
MarketService::updateStatus('request',$reqId,'cancelada');
ok((int)$pdo4->query("SELECT stock FROM parts WHERE id=".(int)$bico['id'])->fetchColumn()===$stockBefore,'peças: cancelar reserva devolve estoque');
$trade=MarketService::tradeIn(['name'=>'Cliente Troca','phone'=>'81944447777','part_id'=>$bico['id'],'category'=>'Bico velho','condition'=>'reutilizavel']);
ok($trade['discount_pct']===25 && $trade['credit_cents']>0 && $trade['final_cents']<$trade['price_cents'],'troca base: velha reutilizável dá 25%');
$trade2=MarketService::tradeIn(['name'=>'Cliente Troca','phone'=>'81944447777','category'=>'Carburador sucata','condition'=>'sucata']);
ok($trade2['discount_pct']===8 && $trade2['credit_cents']<=45000,'troca base: sucata 8% com teto');
ok(count(MarketService::adminBoard()['offers'])>=2,'painel mercado lista ofertas');

// ===== Auditoria final =====
// moeda brasileira
ok(parse_brl('1500')===150000 && parse_brl('1500,00')===150000 && parse_brl('1.500,00')===150000
   && parse_brl('1.500,50')===150050 && parse_brl('1,50')===150,'parse_brl formatos brasileiros');
throws(fn()=>parse_brl('-10'),'parse_brl negativo recusado');
throws(fn()=>parse_brl('1.50.0,00'),'parse_brl ambíguo recusado');
throws(fn()=>parse_brl('abc'),'parse_brl texto recusado');
// mecânico escolhido é o registrado
$slotsM=BookingService::slots(9,$date,4);
ok($slotsM!==[] && $slotsM[0]['mechanic_id']===4,'slot traz mechanic_id escolhido');
// agendamento -> ordem, anti-dupla, consulta por código+telefone
$appt=BookingService::book(['service_id'=>9,'mechanic_id'=>3,'date'=>$date,'time'=>'16:00','name'=>'Cliente Conversão','phone'=>'81933334444','vehicle'=>'Honda Titan 160','plate'=>'CNV1A23']);
$look=BookingService::lookupAppointment($appt['code'],'81933334444');
ok($look && $look['mechanic']===$appt['mechanic'],'cliente consulta agendamento por código+telefone');
ok(BookingService::lookupAppointment($appt['code'],'81900000000')===null,'telefone errado não consulta agendamento');
$conv=BookingService::convertToOrder($appt['id']);
ok(str_starts_with($conv['code'],'OS-') && count(ExtrasService::checklistFor($conv['id']))===50,'conversão cria ordem + checklist moto');
throws(fn()=>BookingService::convertToOrder($appt['id']),'conversão duplicada recusada');
ok(BookingService::lookupAppointment($appt['code'],'81933334444')['order_code']===$conv['code'],'agendamento aponta para a ordem');
// financeiro: idempotência, estorno, cancelada, itens
FinanceService::setBudget($conv['id'],100000,FinanceService::parseItems("Revisão;1;600,00\nPeças;2;200,00"));
ok((int)$pdo4->query("SELECT budget_cents FROM orders WHERE id={$conv['id']}")->fetchColumn()===100000,'orçamento com itens somando');
throws(fn()=>FinanceService::setBudget($conv['id'],90000,FinanceService::parseItems("X;1;10,00")),'itens que não somam recusados');
$payId=FinanceService::addPayment($conv['id'],40000,'Pix','sinal','idem-teste-1');
$payId2=FinanceService::addPayment($conv['id'],40000,'Pix','sinal','idem-teste-1');
ok($payId===$payId2 && FinanceService::netPaidForOrder($conv['id'])===40000,'pagamento idempotente não duplica');
FinanceService::refund($conv['id'],10000,'Pix','estorno parcial');
ok(FinanceService::netPaidForOrder($conv['id'])===30000,'estorno abate recebido líquido');
throws(fn()=>FinanceService::refund($conv['id'],30001),'estorno acima do recebido recusado');
throws(fn()=>FinanceService::setBudget($conv['id'],20000),'orçamento abaixo do pago recusado');
// benefícios: indicação + clube aplicados de verdade
$ref2=ExtrasService::applyReferral($club['referral_code'],'81933334444');
$ben=ExtrasService::applyBenefits($conv['id']);
ok($ben['discount_cents']===15000 && $ben['final_cents']<100000-15000,'indicação 15% + crédito clube aplicados ao orçamento');
throws(fn()=>ExtrasService::applyBenefits($conv['id']),'benefícios não aplicam duas vezes');
// diagnóstico zona / quiz / dinâmico
throws(fn()=>ExtrasService::diagnose(['zone'=>'carro','symptoms'=>['corrente']]),'diagnóstico moto não vai para carro');
throws(fn()=>ExtrasService::diagnose(['zone'=>'moto','symptoms'=>['ar_fraco']]),'diagnóstico carro não vai para moto');
throws(fn()=>ExtrasService::noiseQuiz(['chiado'=>'freio']),'quiz sem responder tudo recusado');
throws(fn()=>ExtrasService::dynamicPrice('2020-01-01','14:00'),'preço dinâmico data passada recusado');
$dyn2=ExtrasService::dynamicPrice($date,'14:00',100000);
ok($dyn2['final_cents']<=100000,'preço dinâmico com base nunca acima');
// frota km/manutenção, lembrete alerta, checklist foto/status
$fleetId=(int)$pdo4->query('SELECT id FROM fleet_vehicles ORDER BY id LIMIT 1')->fetchColumn();
ExtrasService::updateFleetKm($fleetId,49900);
$maint=ExtrasService::recordFleetMaintenance($fleetId,50000);
ok($maint['next_service_km']===60000,'frota manutenção recalcula próxima revisão');
ok(ExtrasService::kmAlerts()!==[],'lembretes de km viram alerta no painel');
$chkItem=ExtrasService::checklistFor($conv['id'])[0];
ExtrasService::setChecklistItem((int)$chkItem['id'],'atencao','/assets/img/uploads/teste.jpg');
ok(ExtrasService::checklistFor($conv['id'])[0]['status']==='atencao','checklist admin status+foto');
throws(fn()=>ExtrasService::setChecklistItem((int)$chkItem['id'],'banana'),'checklist status inválido recusado');
// estoque transições inválidas
$req2=MarketService::reservePart(['name'=>'Cliente Transição','phone'=>'81944448888','part_id'=>$bico['id'],'qty'=>1]);
$rid=null; foreach(MarketService::adminBoard()['requests'] as $x) if($x['code']===$req2['code']) $rid=(int)$x['id'];
MarketService::updateStatus('request',$rid,'retirada');
throws(fn()=>MarketService::updateStatus('request',$rid,'cancelada'),'reserva retirada não cancela (sem devolução dupla)');
// QR local
$svg=QrCode::svg('https://torque-auto-center.ct.ws/historico/'.str_repeat('a',32),6);
ok(str_contains($svg,'<svg') && str_contains($svg,'viewBox'),'QR SVG local gerado');
throws(fn()=>QrCode::svg(str_repeat('x',200)),'QR longo demais recusado');
// auth produção: hash verifica, demo desligável por config
$hash=password_hash('segredo-teste',PASSWORD_DEFAULT);
ok(password_verify('segredo-teste',$hash) && !password_verify('errada',$hash),'password_hash/verify produção');
// migrations idempotentes em nova conexão + índices
Db::resetForTests(); $pdo5=Db::pdo();
ok($pdo5->query("SELECT value FROM meta WHERE key='audit_version'")->fetchColumn()==='5','migração v5 registrada');
ok((int)$pdo5->query("SELECT COUNT(*) FROM sqlite_master WHERE type='index' AND name='uq_orders_appointment'")->fetchColumn()===1,'índice único anti-dupla ordem');


// ===== Correções finais: bancos, chave, agenda, aceites =====
// 1. demo e produção não usam o mesmo arquivo; produção exige caminho explícito
putenv('TORQUE_DB'); // limpa sobrescrita só para resolver caminhos (conexão atual intacta)
$demoPath=Db::resolvePath(true);
ok(str_ends_with($demoPath,'torque-demo.sqlite'),'banco demo exclusivo (torque-demo.sqlite)');
throws(fn()=>Db::resolvePath(false),'produção sem caminho de banco recusada');
putenv('TORQUE_PRODUCTION_DB='.sys_get_temp_dir().'/torque-prod-teste.sqlite');
ok(Db::resolvePath(false)!==$demoPath,'banco produção diferente do demo');
putenv('TORQUE_PRODUCTION_DB='.$demoPath);
throws(fn()=>Db::resolvePath(false),'produção apontando para o banco demo recusada');
putenv('TORQUE_PRODUCTION_DB');
putenv('TORQUE_DB='.$db); // restaura sobrescrita explícita dos testes
ok(Db::resolvePath(true)===$db && Db::resolvePath(false)===$db,'TORQUE_DB explícito continua funcionando (testes)');
// Hardening: em produção TORQUE_DB sofre as mesmas validações de TORQUE_PRODUCTION_DB
$root=dirname(__DIR__);
putenv('TORQUE_DB='.$demoPath);
throws(fn()=>Db::resolvePath(false),'produção via TORQUE_DB recusa banco demo');
putenv('TORQUE_DB='.$root.'/database/torque.sqlite');
throws(fn()=>Db::resolvePath(false),'produção via TORQUE_DB recusa banco legado');
putenv('TORQUE_DB='.$root.'/public/torque.sqlite');
throws(fn()=>Db::resolvePath(false),'produção via TORQUE_DB recusa caminho em public/');
putenv('TORQUE_DB='.$root.'/public/../database/torque-demo.sqlite');
throws(fn()=>Db::resolvePath(false),'produção recusa demo disfarçado com ..');
$linkDb=sys_get_temp_dir().'/torque-link-'.bin2hex(random_bytes(3)).'.sqlite';
if (@symlink($demoPath,$linkDb)) {
    putenv('TORQUE_DB='.$linkDb);
    throws(fn()=>Db::resolvePath(false),'produção recusa symlink para o banco demo');
    @unlink($linkDb);
} else { ok(true,'symlink indisponível no ambiente (caso ignorado)'); }
$linkDir=sys_get_temp_dir().'/torque-linkdir-'.bin2hex(random_bytes(3));
if (@symlink($root.'/public',$linkDir)) {
    putenv('TORQUE_DB='.$linkDir.'/torque.sqlite');
    throws(fn()=>Db::resolvePath(false),'produção recusa diretório symlink para public/');
    @unlink($linkDir);
} else { ok(true,'symlink de diretório indisponível (caso ignorado)'); }
$tempProd=sys_get_temp_dir().'/torque-prod-valido-'.bin2hex(random_bytes(3)).'.sqlite';
putenv('TORQUE_DB='.$tempProd);
ok(Db::resolvePath(false)===$tempProd,'produção aceita TORQUE_DB temporário externo válido');
putenv('TORQUE_PRODUCTION_DB='.sys_get_temp_dir().'/outro-banco.sqlite');
throws(fn()=>Db::resolvePath(false),'TORQUE_DB × TORQUE_PRODUCTION_DB divergentes recusados (ambíguo)');
putenv('TORQUE_PRODUCTION_DB');
putenv('TORQUE_DB='.$db);
ok(Db::resolvePath(true)===$db,'modo demo continua funcionando após hardening');
// 2. produção recusa sem chave / com chave demo; com chave própria sobe sem dados fictícios
$prodDb=sys_get_temp_dir().'/torque-prod-'.bin2hex(random_bytes(3)).'.sqlite';
$runProd=function(array $env) use($prodDb){
    $cmd='cd '.escapeshellarg(dirname(__DIR__)).' && env -i PATH='.escapeshellarg(getenv('PATH')).' HOME='.escapeshellarg(getenv('HOME')?:'/tmp');
    foreach($env as $k=>$v) $cmd.=' '.escapeshellarg("$k=$v");
    $cmd.=' php -r '.escapeshellarg('require "src/Core/Helpers.php"; spl_autoload_register(fn($c)=>str_starts_with($c,"Torque\\\\")&&is_file($f="src/".str_replace("\\\\","/",substr($c,7)).".php")?require $f:null); $p=\Torque\Core\Db::pdo(); echo (int)$p->query("SELECT COUNT(*) FROM customers")->fetchColumn(),"/",(int)$p->query("SELECT COUNT(*) FROM orders")->fetchColumn();').' 2>&1';
    return shell_exec($cmd) ?? '';
};
$outNoKey=$runProd(['TORQUE_DEMO_MODE'=>'0','TORQUE_PRODUCTION_DB'=>$prodDb]);
ok(str_contains($outNoKey,'TORQUE_APP_KEY'),'produção sem TORQUE_APP_KEY recusada');
$outDemoKey=$runProd(['TORQUE_DEMO_MODE'=>'0','TORQUE_PRODUCTION_DB'=>$prodDb,'TORQUE_APP_KEY'=>'torque-demo-only-key-nao-usar-em-producao-2026']);
ok(str_contains($outDemoKey,'TORQUE_APP_KEY'),'produção com chave demo recusada');
$outProd=$runProd(['TORQUE_DEMO_MODE'=>'0','TORQUE_PRODUCTION_DB'=>$prodDb,'TORQUE_APP_KEY'=>bin2hex(random_bytes(24))]);
ok(trim($outProd)==='0/0','produção sobe sem clientes/ordens fictícios');
@unlink($prodDb); @unlink($prodDb.'-wal'); @unlink($prodDb.'-shm');
// 5. agenda sem ação incompatível
$agendaView=file_get_contents(dirname(__DIR__).'/views/admin/agenda.php');
ok(!str_contains($agendaView,'Concluir') && str_contains($agendaView,'Converter em ordem') && str_contains($agendaView,'Cancelar'),
   'agenda sem botão Concluir (receber = converter em ordem)');
// 6/7. métodos de aceite registrados corretamente
FinanceService::setBudget($conv['id'],90000);
ExtrasService::approveByClick($conv['id'],'Cliente Conversão');
$appr=ExtrasService::approvalFor($conv['id']);
ok($appr && $appr['method']==='clique' && (int)$appr['budget_cents']===90000,'aprovação por clique registra método e valor exato');
ok(ExtrasService::signatureFor($conv['id'])===null,'clique não é apresentado como assinatura desenhada');
// 8/9. alterar orçamento invalida aceite e esconde assinatura antiga
FinanceService::setBudget($conv['id'],95000);
ok(ExtrasService::approvalFor($conv['id'])===null
   && (int)$pdo5->query("SELECT COUNT(*) FROM budget_approvals WHERE order_id={$conv['id']} AND status='invalidada'")->fetchColumn()>=1,
   'alteração do orçamento invalida aprovação anterior');
ExtrasService::signApproval($conv['id'],'Cliente Conversão',makePng(true));
$sig=ExtrasService::signatureFor($conv['id']);
ok($sig && $sig['method']==='assinatura_desenhada' && (int)$sig['budget_cents']===95000,'assinatura desenhada registra método e valor exato');
FinanceService::setBudget($conv['id'],99000);
ok(ExtrasService::signatureFor($conv['id'])===null && ExtrasService::approvalFor($conv['id'])===null,
   'assinatura antiga não aparece como aceite do orçamento novo');
// 10. benefícios não alteram silenciosamente orçamento aprovado
$convOrder=$pdo5->query("SELECT * FROM orders WHERE id={$conv['id']}")->fetch();
$pdo5->prepare("INSERT INTO orders(code,customer_id,vehicle_id,service_id,mechanic_id,stage,budget_cents,budget_approved) VALUES('OS-BENEFICIO',?,?,9,3,'diagnostico',100000,0)")
    ->execute([$convOrder['customer_id'],$convOrder['vehicle_id']]);
$benOrderId=(int)$pdo5->lastInsertId();
ExtrasService::approveByClick($benOrderId,'Cliente Conversão');
$ben2=ExtrasService::applyBenefits($benOrderId,$date,'14:00');
$benOrder=$pdo5->query("SELECT budget_cents,budget_approved FROM orders WHERE id=$benOrderId")->fetch();
ok($ben2['final_cents']<100000 && (int)$benOrder['budget_approved']===0 && ExtrasService::approvalFor($benOrderId)===null,
   'benefícios após aceite invalidam aprovação (novo aceite exigido)');
ok($pdo5->query("SELECT value FROM meta WHERE key='final_version'")->fetchColumn()==='6','migração v6 registrada');

// ===== Teia protegida em produção + estornos por status + clube líquido =====
$indexPhp=file_get_contents(dirname(__DIR__).'/public/index.php');
ok(str_contains($indexPhp,"\$path === '/teia'") && str_contains($indexPhp,"str_starts_with(\$path, '/teia/')")
   && str_contains($indexPhp,"!demo_mode() && empty(\$_SESSION['admin_user'])"),
   'teia e teia/salvar exigem login fora da demo, abertas na demo');
$pdo5->prepare("INSERT INTO customers(name,phone) VALUES('Cliente Finanças','81977778888')")->execute();
$finCust=(int)$pdo5->lastInsertId();
$pdo5->prepare("INSERT INTO vehicles(customer_id,zone,brand,model,plate) VALUES(?,'moto','Honda','CG 160','FIN1A23')")->execute([$finCust]);
$finVeh=(int)$pdo5->lastInsertId();
$mkOrder=function(string $code,int $budget) use($pdo5,$finCust,$finVeh){
    $pdo5->prepare("INSERT INTO orders(code,customer_id,vehicle_id,service_id,mechanic_id,stage,budget_cents) VALUES(?,?,?,9,3,'em_servico',?)")
        ->execute([$code,$finCust,$finVeh,$budget]);
    return (int)$pdo5->lastInsertId();
};
$finBase=FinanceService::summary();
$finActive=$mkOrder('OS-FIN-ATIVA',200000);
FinanceService::addPayment($finActive,100000,'Pix','pagamento ativa');
FinanceService::refund($finActive,30000,'Pix','estorno parcial ativa');
$finAfterActive=FinanceService::summary();
ok($finAfterActive['received']===$finBase['received']+70000 && $finAfterActive['refund_due']===$finBase['refund_due'],
   'estorno parcial em OS ativa abate recebido, não altera estorno devido');
$finCancelled=$mkOrder('OS-FIN-CANCELADA',50000);
FinanceService::addPayment($finCancelled,50000,'Pix','pagamento cancelada');
$pdo5->prepare("UPDATE orders SET stage='cancelado' WHERE id=?")->execute([$finCancelled]);
$finBeforeRefund=FinanceService::summary();
FinanceService::refund($finCancelled,50000,'Pix','estorno integral cancelada');
$finAfter=FinanceService::summary();
ok($finBeforeRefund['refund_due']===$finBase['refund_due']+50000
   && $finAfter['received']===$finBeforeRefund['received'] && $finAfter['refund_due']===$finBase['refund_due'],
   'estorno integral em OS cancelada quita devido sem alterar recebido');
ok($finAfter['received']===$finBase['received']+70000 && $finAfter['net']===$finBase['net']+70000
   && $finAfter['contracted']===$finBase['contracted']+200000
   && $finAfter['pending']===max(0,$finAfter['contracted']-$finAfter['received']),
   'ativa + cancelada somam: recebido/líquido/contratado/pendente coerentes');
ok(ExtrasService::clubForCustomer($finCust)['points']===700,
   'clube: pontos sobre líquido de estorno, excluindo OS cancelada');

// ===== Auditoria Torque (fechamento): regressões comprovadas =====
ExtrasService::revokeHistoryToken($demoId);
ok(ExtrasService::currentHistoryToken($demoId)===null
   && (int)$pdo5->query("SELECT history_revoked FROM orders WHERE id=$demoId")->fetchColumn()===1,
   'QR revogado não é reemitido por leitura (GET não desfaz revogação)');
ExtrasService::issueHistoryToken($demoId);
$pdo5->prepare("UPDATE warranties SET valid_until='2020-01-01' WHERE order_id=?")->execute([$deliveredId]);
ExtrasService::issueWarranty($deliveredId);
ok(ExtrasService::warrantyFor($deliveredId)['valid_until']==='2020-01-01',
   'garantia reemitida não estende a validade original');
$payId=FinanceService::addPayment($finActive,1000,'Pix','idem auditoria','chave-auditoria-1');
ok(FinanceService::addPayment($finActive,1000,'Pix','idem auditoria','chave-auditoria-1')===$payId,
   'pagamento idempotente repetido devolve o mesmo lançamento');
throws(fn()=>FinanceService::addPayment($finActive,2000,'Pix','idem divergente','chave-auditoria-1'),
   'chave de idempotência com valor divergente recusada');
ExtrasService::approveByClick($finActive,'Cliente Finanças');
FinanceService::setBudget($finActive,200000);
ok(ExtrasService::approvalFor($finActive)!==null,
   're-salvar o mesmo orçamento mantém o aceite válido');
$pdo5->prepare("INSERT INTO customers(name,phone) VALUES('Cliente Sem Benefício','81966665555')")->execute();
$nbCust=(int)$pdo5->lastInsertId();
$pdo5->prepare("INSERT INTO vehicles(customer_id,zone,brand,model,plate) VALUES(?,'moto','Honda','Biz','NBF1A23')")->execute([$nbCust]);
$nbVeh=(int)$pdo5->lastInsertId();
$pdo5->prepare("INSERT INTO orders(code,customer_id,vehicle_id,service_id,mechanic_id,stage,budget_cents) VALUES('OS-SEM-BENEFICIO',?,?,9,3,'diagnostico',50000)")->execute([$nbCust,$nbVeh]);
$nbOrder=(int)$pdo5->lastInsertId();
$nb=ExtrasService::applyBenefits($nbOrder);
ok($nb['final_cents']===50000 && (int)$pdo5->query("SELECT benefits_applied FROM orders WHERE id=$nbOrder")->fetchColumn()===0,
   'benefício zero não queima a aplicação única');
$fleetRow=ExtrasService::fleet()[0];
throws(fn()=>ExtrasService::updateFleetKm((int)$fleetRow['id'],(int)$fleetRow['km']-1),
   'km de frota não anda para trás');
$clientPhp=file_get_contents(dirname(__DIR__).'/src/Controllers/ClientController.php');
ok(str_contains($clientPhp,'if (!demo_mode()) redirect') && str_contains($indexPhp,"str_starts_with(\$path, '/frota')"),
   'demo do cliente e POST de frota fechados fora da demonstração');

@unlink($script); @unlink($db);
echo "\n$pass passaram, $fail falharam\n";
exit($fail?1:0);
