<?php
declare(strict_types=1);
// Servidor local (php -S): entrega arquivos estáticos de public/ direto
if (PHP_SAPI === 'cli-server') {
    $static = __DIR__ . parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if (is_file($static)) return false;
}
date_default_timezone_set('America/Recife');
session_start(['cookie_httponly'=>true,'cookie_samesite'=>'Lax']);
require dirname(__DIR__) . '/src/Core/Helpers.php';
spl_autoload_register(function ($class) {
    $prefix = 'Torque\\';
    if (str_starts_with($class, $prefix)) {
        $file = dirname(__DIR__) . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) require $file;
    }
});
use Torque\Controllers\{SiteController, ClientController, AdminController};

header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; script-src 'self' 'unsafe-inline'; base-uri 'self'; form-action 'self' https://wa.me");
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('X-Frame-Options: SAMEORIGIN');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = rtrim($path, '/') ?: '/';

// Verificação de origem com host+porta (lição Dominus: HTTP_HOST inclui porta)
if ($method === 'POST') {
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin !== '') {
        $host = $_SERVER['HTTP_HOST'] ?? '';
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        if ($origin !== $scheme . '://' . $host) { http_response_code(403); echo 'Origem não permitida.'; exit; }
    }
    if (!csrf_ok()) { http_response_code(403); echo 'Token de segurança inválido. Volta e tenta de novo.'; exit; }
}

$routes = [
    'GET /' => [SiteController::class,'home'],
    'GET /servicos' => [SiteController::class,'services'],
    'GET /agendar' => [SiteController::class,'booking'],
    'POST /agendar' => [SiteController::class,'book'],
    'GET /api/horarios' => [SiteController::class,'slotsApi'],
    'GET /simulador' => [SiteController::class,'simulator'],
    'POST /simulador' => [SiteController::class,'simulate'],
    'GET /garagem' => [SiteController::class,'garage'],
    'GET /api/garagem' => [SiteController::class,'garageApi'],
    'GET /api/acompanhar/status' => [ClientController::class,'statusApi'],
    'POST /painel/ordens/atualizacao' => [AdminController::class,'orderEvent'],
    'GET /diagnostico' => [SiteController::class,'diagnostico'],
    'POST /diagnostico' => [SiteController::class,'diagnosticoStore'],
    'POST /quiz-barulho' => [SiteController::class,'quizBarulho'],
    'GET /antes-depois' => [SiteController::class,'antesDepois'],
    'GET /clube' => [SiteController::class,'clube'],
    'POST /clube/indicar' => [SiteController::class,'clubeIndicar'],
    'GET /frota' => [SiteController::class,'frota'],
    'POST /frota' => [SiteController::class,'frotaStore'],
    'GET /teia' => [SiteController::class,'teia'],
    'POST /teia/salvar' => [SiteController::class,'teiaSalvar'],
    'POST /acompanhar/avaliar' => [ClientController::class,'review'],
    'POST /acompanhar/lembrete-km' => [ClientController::class,'kmReminder'],
    'POST /acompanhar/assinar' => [ClientController::class,'sign'],
    'GET /acompanhar/historico.pdf' => [ClientController::class,'historyPdf'],
    'GET /painel/inteligencia' => [AdminController::class,'inteligencia'],
    'POST /painel/checklist' => [AdminController::class,'checklistToggle'],
    'GET /compramos-seu-veiculo' => [SiteController::class,'compramos'],
    'POST /compramos-seu-veiculo' => [SiteController::class,'compramosStore'],
    'GET /pecas' => [SiteController::class,'pecas'],
    'POST /pecas/reservar' => [SiteController::class,'pecasReservar'],
    'POST /pecas/troca' => [SiteController::class,'pecasTroca'],
    'GET /onde-estamos' => [SiteController::class,'ondeEstamos'],
    'GET /painel/mercado' => [AdminController::class,'mercado'],
    'POST /painel/mercado/status' => [AdminController::class,'mercadoStatus'],
    'GET /contato' => [SiteController::class,'contact'],
    'POST /contato' => [SiteController::class,'contactStore'],
    'GET /acompanhar' => [ClientController::class,'index'],
    'POST /acompanhar/entrar' => [ClientController::class,'login'],
    'POST /acompanhar/demo' => [ClientController::class,'demo'],
    'POST /acompanhar/sair' => [ClientController::class,'logout'],
    'POST /acompanhar/aprovar' => [ClientController::class,'approve'],
    'GET /acompanhar/calendario.ics' => [ClientController::class,'ics'],
    'GET /painel' => [AdminController::class,'dashboard'],
    'GET /painel/ordens' => [AdminController::class,'orders'],
    'POST /painel/ordens/etapa' => [AdminController::class,'orderStage'],
    'POST /painel/ordens/orcamento' => [AdminController::class,'orderBudget'],
    'POST /painel/ordens/pagamento' => [AdminController::class,'orderPayment'],
    'GET /painel/agenda' => [AdminController::class,'agenda'],
    'POST /painel/agenda/status' => [AdminController::class,'appointmentStatus'],
    'GET /painel/veiculos' => [AdminController::class,'vehicles'],
    'GET /painel/mecanicos' => [AdminController::class,'mechanics'],
    'GET /painel/estoque' => [AdminController::class,'parts'],
    'POST /painel/estoque/ajuste' => [AdminController::class,'partAdjust'],
    'GET /painel/caixa' => [AdminController::class,'cashflow'],
    'POST /painel/caixa/despesa' => [AdminController::class,'expenseStore'],
    'GET /painel/mensagens' => [AdminController::class,'messages'],
    'POST /painel/mensagens/status' => [AdminController::class,'messageStatus'],
];
if ($method === 'GET' && preg_match('#^/historico/([a-f0-9]{16})$#', $path, $m)) { SiteController::historico($m[1]); exit; }
$key = $method . ' ' . $path;
if (isset($routes[$key])) { call_user_func($routes[$key]); exit; }
http_response_code(404);
SiteController::render('Página não encontrada', '<section><div class="wrap"><h2 style="font-size:54px">404 — fora da pista</h2><p style="color:var(--mut)">Essa página não existe na oficina.</p><a class="btn" href="/">Voltar para o início</a></div></section>');
