<?php
declare(strict_types=1);
namespace Torque\Controllers;
use Torque\Core\Db;
use Torque\Services\{BookingService, RevisionService, GarageService, ExtrasService, MarketService};

final class SiteController
{
    public static function render(string $title, string $content): void
    {
        require dirname(__DIR__,2) . '/views/layout.php';
    }
    public static function home(): void
    {
        $pdo = Db::pdo();
        $services = $pdo->query('SELECT * FROM services WHERE active=1 ORDER BY zone,id')->fetchAll();
        $mechanics = $pdo->query('SELECT * FROM mechanics WHERE active=1 ORDER BY id')->fetchAll();
        $board = GarageService::liveBoard();
        ob_start(); require dirname(__DIR__,2) . '/views/site/home.php'; $content = ob_get_clean();
        self::render('Oficina para carro e moto', $content);
    }
    public static function services(): void
    {
        $zone = ($_GET['zona'] ?? '') === 'moto' ? 'moto' : 'carro';
        $st = Db::pdo()->prepare('SELECT * FROM services WHERE zone=? AND active=1 ORDER BY id'); $st->execute([$zone]);
        $services = $st->fetchAll();
        ob_start(); require dirname(__DIR__,2) . '/views/site/services.php'; $content = ob_get_clean();
        self::render($zone === 'carro' ? 'Car Zone' : 'Moto Zone', $content);
    }
    public static function booking(): void
    {
        $pdo = Db::pdo();
        $services = $pdo->query('SELECT * FROM services WHERE active=1 ORDER BY zone,id')->fetchAll();
        $mechanics = $pdo->query('SELECT * FROM mechanics WHERE active=1 ORDER BY name')->fetchAll();
        $zone = ($_GET['zona'] ?? '') === 'moto' ? 'moto' : 'carro';
        $serviceId = (int)($_GET['servico'] ?? 0);
        $sim = null; $prefillDate = '';
        if (!empty($_GET['sim'])) {
            $st = $pdo->prepare('SELECT * FROM simulations WHERE code=?');
            $st->execute([strtoupper(trim((string)$_GET['sim']))]); $sim = $st->fetch() ?: null;
            if ($sim) { $zone = $sim['zone']; $serviceId = (int)$sim['service_id']; }
            if (!empty($_GET['data']) && BookingService::validDate((string)$_GET['data'])) $prefillDate = (string)$_GET['data'];
        }
        ob_start(); require dirname(__DIR__,2) . '/views/site/booking.php'; $content = ob_get_clean();
        self::render('Agendar', $content);
    }
    public static function book(): void
    {
        try {
            $r = BookingService::book($_POST);
            flash("Agendamento confirmado! Código {$r['code']} — {$r['service']} com {$r['mechanic']}, " . date('d/m/Y', strtotime($r['date'])) . " às {$r['time']}. Guarda o código.");
            redirect('/agendar');
        } catch (\Throwable $e) { flash($e->getMessage(), 'err'); redirect('/agendar'); }
    }
    public static function slotsApi(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        $slots = BookingService::slots((int)($_GET['service_id'] ?? 0), (string)($_GET['date'] ?? ''), isset($_GET['mechanic_id']) && $_GET['mechanic_id'] !== '' ? (int)$_GET['mechanic_id'] : null);
        echo json_encode(['slots' => $slots]);
    }
    public static function simulator(): void
    {
        $input = ['zone'=>($_GET['zona'] ?? '') === 'moto' ? 'moto' : 'carro','km'=>30000];
        $plan = null; $code = null;
        ob_start(); require dirname(__DIR__,2) . '/views/site/simulator.php'; $content = ob_get_clean();
        self::render('Simulador de revisão', $content);
    }
    public static function simulate(): void
    {
        $input = $_POST;
        try {
            if (!rate_limit('sim:' . ($_SERVER['REMOTE_ADDR'] ?? ''), 30, 3600)) throw new \RuntimeException('Muitas simulações seguidas. Espera um pouco.');
            $plan = RevisionService::simulate($input);
            $code = RevisionService::save($input, $plan);
        } catch (\Throwable $e) { flash($e->getMessage(), 'err'); redirect('/simulador'); }
        ob_start(); require dirname(__DIR__,2) . '/views/site/simulator.php'; $content = ob_get_clean();
        self::render('Teu plano de revisão', $content);
    }
    public static function garage(): void
    {
        $board = GarageService::liveBoard();
        ob_start(); require dirname(__DIR__,2) . '/views/site/garage.php'; $content = ob_get_clean();
        self::render('Garagem viva', $content);
    }
    public static function garageApi(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode(GarageService::liveBoard(), JSON_UNESCAPED_UNICODE);
    }
    public static function diagnostico(): void
    {
        $input = ['zone'=>($_GET['zona'] ?? '') === 'moto' ? 'moto' : 'carro','symptoms'=>[]];
        $diag = null; $quizResult = null;
        ob_start(); require dirname(__DIR__,2) . '/views/site/extras.php'; $content = ob_get_clean();
        self::render('Diagnóstico por sintomas e quiz do barulho', $content);
    }
    public static function diagnosticoStore(): void
    {
        $input = $_POST; $quizResult = null;
        try { $diag = ExtrasService::diagnose($_POST); }
        catch (\Throwable $e) { flash($e->getMessage(),'err'); redirect('/diagnostico'); }
        ob_start(); require dirname(__DIR__,2) . '/views/site/extras.php'; $content = ob_get_clean();
        self::render('Resultado do diagnóstico', $content);
    }
    public static function quizBarulho(): void
    {
        $input = ['zone'=>'carro','symptoms'=>[]]; $diag = null;
        try { $quizResult = ExtrasService::noiseQuiz($_POST); }
        catch (\Throwable $e) { flash($e->getMessage(),'err'); redirect('/diagnostico'); }
        ob_start(); require dirname(__DIR__,2) . '/views/site/extras.php'; $content = ob_get_clean();
        self::render('Quiz do barulho', $content);
    }
    public static function antesDepois(): void
    {
        ob_start(); require dirname(__DIR__,2) . '/views/site/antes-depois.php'; $content = ob_get_clean();
        self::render('Antes e depois', $content);
    }
    public static function clube(): void
    {
        $demo = Db::pdo()->query("SELECT customer_id FROM orders WHERE code='TORQUE-DEMO2026'")->fetchColumn();
        $club = ExtrasService::clubForCustomer((int)$demo);
        // Próximo dia válido (amanhã pode ser domingo: oficina fechada).
        $nextValid = date('Y-m-d', strtotime('+1 day'));
        for ($i = 1; $i <= 7 && !BookingService::validDate($nextValid); $i++)
            $nextValid = date('Y-m-d', strtotime("+$i days"));
        $date = (string)($_GET['data'] ?? $nextValid);
        $time = (string)($_GET['hora'] ?? '14:00');
        if (!BookingService::validDate($date)) $date = $nextValid;
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) $time = '14:00';
        $base = max(0, min(100000000, (int)($_GET['base'] ?? 0)));
        try { $dyn = ExtrasService::dynamicPrice($date, $time, $base); }
        catch (\Throwable) { $dyn = ExtrasService::dynamicPrice($nextValid, '14:00', $base); }
        ob_start(); require dirname(__DIR__,2) . '/views/site/clube.php'; $content = ob_get_clean();
        self::render('Clube Torque', $content);
    }
    public static function clubeIndicar(): void
    {
        try { $r = ExtrasService::applyReferral((string)($_POST['code'] ?? ''), (string)($_POST['phone'] ?? ''));
            flash("Indicação ativada: {$r['discount_pct']}% na primeira ordem. Quem indicou ganhou {$r['referrer_points']} pontos."); }
        catch (\Throwable $e) { flash($e->getMessage(),'err'); }
        redirect('/clube');
    }
    public static function frota(): void
    {
        $fleet = ExtrasService::fleet();
        ob_start(); require dirname(__DIR__,2) . '/views/site/frota.php'; $content = ob_get_clean();
        self::render('Frota de empresas', $content);
    }
    public static function frotaStore(): void
    {
        try { ExtrasService::addFleetVehicle($_POST); flash('Veículo na frota, monitoramento ligado.'); }
        catch (\Throwable $e) { flash($e->getMessage(),'err'); }
        redirect('/frota');
    }
    public static function frotaKm(): void
    {
        try { ExtrasService::updateFleetKm((int)($_POST['id'] ?? 0), (int)($_POST['km'] ?? 0)); flash('Km da frota atualizado.'); }
        catch (\Throwable $e) { flash($e->getMessage(),'err'); }
        redirect('/frota');
    }
    public static function frotaManutencao(): void
    {
        try { $r = ExtrasService::recordFleetMaintenance((int)($_POST['id'] ?? 0), (int)($_POST['km'] ?? 0));
            flash('Manutenção registrada. Próxima revisão: ' . number_format($r['next_service_km'],0,',','.') . ' km.'); }
        catch (\Throwable $e) { flash($e->getMessage(),'err'); }
        redirect('/frota');
    }
    public static function teia(): void
    {
        $blocks = ExtrasService::flowBlocks();
        ob_start(); require dirname(__DIR__,2) . '/views/site/teia.php'; $content = ob_get_clean();
        self::render('Teia de fluxo', $content);
    }
    public static function teiaSalvar(): void
    {
        try { ExtrasService::saveFlowBlock((int)($_POST['id'] ?? 0), (string)($_POST['message'] ?? ''),
            (int)($_POST['x'] ?? 40), (int)($_POST['y'] ?? 40)); flash('Bloco salvo — o assistente já obedece.'); }
        catch (\Throwable $e) { flash($e->getMessage(),'err'); }
        redirect('/teia');
    }
    public static function historico(string $token): void
    {
        if (!rate_limit('historico:' . client_ip(), 60, 3600)) { http_response_code(429); self::render('Muitas consultas','<section><div class="wrap"><h2>Espera um pouco</h2></div></section>'); return; }
        $order = ExtrasService::orderByHistoryToken($token);
        if (!$order) { http_response_code(404); self::render('Histórico não encontrado','<section><div class="wrap"><h2>QR inválido</h2></div></section>'); return; }
        $events = GarageService::eventsFor((int)$order['id']);
        $warranty = ExtrasService::warrantyFor((int)$order['id']);
        $check = ExtrasService::checklistFor((int)$order['id']);
        $checkDone = count(array_filter($check, fn($i)=>$i['status']==='ok'));
        ob_start(); require dirname(__DIR__,2) . '/views/site/historico.php'; $content = ob_get_clean();
        self::render('Histórico do veículo', $content);
    }

    public static function compramos(): void
    {
        $offer = null;
        ob_start(); require dirname(__DIR__,2) . '/views/site/mercado.php'; $content = ob_get_clean();
        self::render('Compramos seu veículo', $content);
    }
    public static function compramosStore(): void
    {
        if (!empty($_POST['website'])) { flash('Oferta enviada. Obrigado!'); redirect('/compramos-seu-veiculo'); }
        if (!rate_limit('offer:' . ($_SERVER['REMOTE_ADDR'] ?? ''), 10, 3600)) { flash('Muitas ofertas seguidas. Tenta daqui a pouco.','err'); redirect('/compramos-seu-veiculo'); }
        try { $offer = MarketService::submitVehicleOffer($_POST); }
        catch (\Throwable $e) { flash($e->getMessage(),'err'); redirect('/compramos-seu-veiculo'); }
        ob_start(); require dirname(__DIR__,2) . '/views/site/mercado.php'; $content = ob_get_clean();
        self::render('Faixa estimada do seu veículo', $content);
    }
    public static function pecas(): void
    {
        $system = (string)($_GET['sistema'] ?? ''); $zone = (string)($_GET['zona'] ?? ''); $q = (string)($_GET['q'] ?? '');
        $parts = MarketService::catalog($system,$zone,$q); $allParts = MarketService::catalog();
        $reserved = null; $trade = null;
        ob_start(); require dirname(__DIR__,2) . '/views/site/pecas.php'; $content = ob_get_clean();
        self::render('Peças de injeção e carburado', $content);
    }
    public static function pecasReservar(): void
    {
        if (!rate_limit('part:' . ($_SERVER['REMOTE_ADDR'] ?? ''), 20, 3600)) { flash('Muitas reservas seguidas.','err'); redirect('/pecas'); }
        try { $reserved = MarketService::reservePart($_POST); }
        catch (\Throwable $e) { flash($e->getMessage(),'err'); redirect('/pecas'); }
        $system='';$zone='';$q='';$parts=MarketService::catalog();$allParts=$parts;$trade=null;
        ob_start(); require dirname(__DIR__,2) . '/views/site/pecas.php'; $content = ob_get_clean();
        self::render('Peça reservada', $content);
    }
    public static function pecasTroca(): void
    {
        if (!rate_limit('trade:' . ($_SERVER['REMOTE_ADDR'] ?? ''), 20, 3600)) { flash('Muitas simulações seguidas.','err'); redirect('/pecas#troca'); }
        try { $trade = MarketService::tradeIn($_POST); }
        catch (\Throwable $e) { flash($e->getMessage(),'err'); redirect('/pecas#troca'); }
        $system='';$zone='';$q='';$parts=MarketService::catalog();$allParts=$parts;$reserved=null;
        ob_start(); require dirname(__DIR__,2) . '/views/site/pecas.php'; $content = ob_get_clean();
        self::render('Desconto da troca da base', $content);
    }
    public static function ondeEstamos(): void
    {
        ob_start(); require dirname(__DIR__,2) . '/views/site/onde-estamos.php'; $content = ob_get_clean();
        self::render('Onde estamos', $content);
    }
    public static function contact(): void
    {
        ob_start(); require dirname(__DIR__,2) . '/views/site/contact.php'; $content = ob_get_clean();
        self::render('Contato', $content);
    }
    public static function contactStore(): void
    {
        if (!empty($_POST['website'])) { flash('Mensagem enviada. Obrigado!'); redirect('/contato'); } // honeypot
        $name = trim((string)($_POST['name'] ?? '')); $email = trim((string)($_POST['email'] ?? ''));
        $msg = trim((string)($_POST['message'] ?? ''));
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($msg) < 5) { flash('Preenche nome, e-mail válido e mensagem.', 'err'); redirect('/contato'); }
        if (!rate_limit('contact:' . ($_SERVER['REMOTE_ADDR'] ?? '') . ':' . strtolower($email), 5, 3600)) { flash('Muitas mensagens seguidas. Tenta daqui a pouco.', 'err'); redirect('/contato'); }
        Db::pdo()->prepare('INSERT INTO contact_messages(name,email,phone,message) VALUES(?,?,?,?)')
            ->execute([$name,$email,trim((string)($_POST['phone'] ?? '')) ?: null,$msg]);
        flash('Mensagem registrada na oficina. A equipe responde pelo e-mail informado (demonstração).');
        redirect('/contato');
    }
}
