<?php
declare(strict_types=1);
namespace Torque\Controllers;
use Torque\Core\Db;
use Torque\Services\{FinanceService, GarageService, ExtrasService, MarketService, BookingService};

final class AdminController
{
    private static function page(string $tab, string $title, array $data = []): void
    {
        extract($data);
        ob_start(); require dirname(__DIR__,2) . '/views/admin/' . $tab . '.php'; $content = ob_get_clean();
        SiteController::render($title, $content);
    }
    public static function loginForm(): void
    {
        if (demo_mode()) redirect('/painel');
        $content = '<section><div class="wrap" style="max-width:520px"><p class="eyebrow">Painel · produção</p>'
            . '<h2 class="big-title">ENTRAR</h2><form method="post" action="/painel/login" class="panel">' . csrf_field()
            . '<label>Usuário <input name="username" required autocomplete="username"></label>'
            . '<label>Senha <input name="password" type="password" required autocomplete="current-password"></label>'
            . '<p><button class="btn">Entrar no painel</button></p></form></div></section>';
        SiteController::render('Entrar no painel', $content);
    }
    public static function login(): void
    {
        if (demo_mode()) redirect('/painel');
        if (!rate_limit('admin-login:' . client_ip(), 8, 900)) { flash('Muitas tentativas. Espera um pouco.','err'); redirect('/painel/login'); }
        $cfg = torque_config(); $user = trim((string)($_POST['username'] ?? ''));
        $hash = (string)($cfg['admin_password_hash'] ?? '');
        // usuário do ambiente ou admin_users; senha só via password_hash, nunca hardcoded
        $st = Db::pdo()->prepare('SELECT password_hash FROM admin_users WHERE username=?'); $st->execute([$user]);
        $dbHash = (string)($st->fetchColumn() ?: '');
        $ok = false;
        if ($dbHash !== '') $ok = password_verify((string)($_POST['password'] ?? ''), $dbHash);
        elseif ($hash !== '' && hash_equals((string)$cfg['admin_user'], $user)) $ok = password_verify((string)($_POST['password'] ?? ''), $hash);
        if (!$ok) { flash('Usuário ou senha não conferem.','err'); redirect('/painel/login'); }
        session_regenerate_id(true);
        $_SESSION['admin_user'] = $user;
        redirect('/painel');
    }
    public static function logout(): void
    {
        unset($_SESSION['admin_user']); session_regenerate_id(true); redirect('/');
    }
    public static function dashboard(): void
    {
        $pdo = Db::pdo(); $tz = new \DateTimeZone('America/Recife'); $today = (new \DateTimeImmutable('now',$tz))->format('Y-m-d');
        $k = [
            'open' => (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE stage NOT IN('entregue','cancelado')")->fetchColumn(),
            'ready' => (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE stage='pronto'")->fetchColumn(),
            'today' => (int)$pdo->query("SELECT COUNT(*) FROM appointments WHERE date='$today' AND status<>'cancelado'")->fetchColumn(),
            'low' => (int)$pdo->query('SELECT COUNT(*) FROM parts WHERE stock<=min_stock')->fetchColumn(),
        ];
        $fin = FinanceService::summary();
        $byStage = $pdo->query('SELECT stage,COUNT(*) c FROM orders GROUP BY stage')->fetchAll();
        $months = [];
        for ($i=5;$i>=0;$i--) {
            $d = (new \DateTimeImmutable('first day of this month',$tz))->modify("-$i months");
            $st = $pdo->prepare('SELECT COALESCE(SUM(amount_cents),0) FROM payments WHERE substr(paid_at,1,7)=?');
            $st->execute([$d->format('Y-m')]); $months[] = ['label'=>$d->format('m/y'),'value'=>(int)$st->fetchColumn()];
        }
        $next = $pdo->prepare("SELECT a.*,c.name customer,s.name service,m.name mechanic FROM appointments a JOIN customers c ON c.id=a.customer_id JOIN services s ON s.id=a.service_id JOIN mechanics m ON m.id=a.mechanic_id WHERE (a.date>? OR (a.date=? AND a.start_time>=?)) AND a.status<>'cancelado' ORDER BY a.date,a.start_time LIMIT 8");
        $next->execute([$today,$today,(new \DateTimeImmutable('now',$tz))->format('H:i')]);
        self::page('dashboard','Painel da oficina',['k'=>$k,'fin'=>$fin,'byStage'=>$byStage,'months'=>$months,'next'=>$next->fetchAll(),'kmAlerts'=>ExtrasService::kmAlerts()]);
    }
    public static function mercado(): void
    { self::page('mercado','Mercado Torque',['board'=>MarketService::adminBoard()]); }
    public static function mercadoStatus(): void
    {
        try { MarketService::updateStatus((string)($_POST['kind'] ?? ''),(int)($_POST['id'] ?? 0),(string)($_POST['status'] ?? ''));
            flash('Mercado atualizado.'); }
        catch (\Throwable $e) { flash($e->getMessage(),'err'); }
        redirect('/painel/mercado');
    }
    public static function inteligencia(): void
    {
        self::page('inteligencia','Inteligência da oficina',[
            'ranking'=>ExtrasService::mechanicRanking(),'forecast'=>ExtrasService::forecast(),
            'heatmap'=>ExtrasService::heatmap(),'queue'=>ExtrasService::liftQueue(),
            'stock'=>ExtrasService::predictiveStock()]);
    }
    public static function checklistToggle(): void
    {
        try {
            $photo = self::saveUpload('photo', 'checklist');
            if (isset($_POST['status'])) ExtrasService::setChecklistItem((int)($_POST['item_id'] ?? $_POST['id'] ?? 0), (string)$_POST['status'], $photo);
            else ExtrasService::toggleChecklist((int)($_POST['id'] ?? 0));
            flash('Checklist atualizado.');
        } catch (\Throwable $e) { flash($e->getMessage(),'err'); }
        redirect('/painel/ordens');
    }
    /** Upload validado: tamanho, mime real, dimensões, nome aleatório. */
    public static function saveUpload(string $field, string $prefix): ?string
    {
        if (empty($_FILES[$field]['tmp_name']) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
        if (($_FILES[$field]['error'] ?? 1) !== UPLOAD_ERR_OK) throw new \RuntimeException('Falha no envio da foto.');
        if ((int)$_FILES[$field]['size'] > 4 * 1024 * 1024) throw new \RuntimeException('Foto acima de 4 MB.');
        $info = getimagesize($_FILES[$field]['tmp_name']);
        $ext = $info ? ([IMAGETYPE_JPEG=>'jpg',IMAGETYPE_PNG=>'png',IMAGETYPE_WEBP=>'webp'][$info[2]] ?? null) : null;
        if (!$ext || $info[0] < 50 || $info[1] < 50 || $info[0] > 6000 || $info[1] > 6000)
            throw new \RuntimeException('Envia foto JPG, PNG ou WebP válida.');
        $dir = dirname(__DIR__,2) . '/public/assets/img/uploads';
        if (!is_dir($dir)) mkdir($dir, 0775, true);
        $name = $prefix . '-' . bin2hex(random_bytes(6)) . '.' . $ext;
        if (!move_uploaded_file($_FILES[$field]['tmp_name'], $dir . '/' . $name)) throw new \RuntimeException('Não consegui salvar a foto.');
        return '/assets/img/uploads/' . $name;
    }
    public static function orders(): void
    {
        $rows = Db::pdo()->query(
            'SELECT o.*,c.name customer,c.phone,v.brand,v.model,v.plate,s.name service,m.name mechanic,
             (SELECT COALESCE(SUM(amount_cents),0) FROM payments p WHERE p.order_id=o.id) paid
             FROM orders o JOIN customers c ON c.id=o.customer_id JOIN vehicles v ON v.id=o.vehicle_id
             LEFT JOIN services s ON s.id=o.service_id LEFT JOIN mechanics m ON m.id=o.mechanic_id ORDER BY o.id DESC')->fetchAll();
        $checklists = []; foreach ($rows as $r) $checklists[(int)$r['id']] = ExtrasService::checklistFor((int)$r['id']);
        self::page('orders','Ordens de serviço',['rows'=>$rows,'checklists'=>$checklists]);
    }
    public static function orderStage(): void
    {
        $id = (int)($_POST['id'] ?? 0); $stage = (string)($_POST['stage'] ?? '');
        $valid = ['recebido','diagnostico','aguardando_peca','em_servico','pronto','entregue','cancelado'];
        if (!in_array($stage,$valid,true)) { flash('Etapa inválida.','err'); redirect('/painel/ordens'); }
        $cur = Db::pdo()->prepare('SELECT stage,mechanic_id FROM orders WHERE id=?'); $cur->execute([$id]); $before = $cur->fetch();
        if (!$before) { flash('Ordem não encontrada.','err'); redirect('/painel/ordens'); }
        $allowed = ['recebido'=>['diagnostico','cancelado'],'diagnostico'=>['aguardando_peca','em_servico','cancelado'],
            'aguardando_peca'=>['em_servico','cancelado'],'em_servico'=>['pronto','aguardando_peca','cancelado'],
            'pronto'=>['entregue','em_servico'],'entregue'=>[],'cancelado'=>[]];
        if ($before['stage'] !== $stage && !in_array($stage, $allowed[$before['stage']] ?? [], true)) {
            flash('Transição de etapa inválida: ' . stage_label($before['stage']) . ' → ' . stage_label($stage) . '.','err'); redirect('/painel/ordens');
        }
        if ($before['stage'] === $stage) { flash('Ordem já está nessa etapa.'); redirect('/painel/ordens'); }
        $st = Db::pdo()->prepare('UPDATE orders SET stage=?,delivered_at=CASE WHEN ?=\'entregue\' THEN CURRENT_TIMESTAMP ELSE delivered_at END,updated_at=CURRENT_TIMESTAMP WHERE id=? AND stage=?'); $st->execute([$stage,$stage,$id,$before['stage']]);
        if ($stage === 'entregue') ExtrasService::issueWarranty($id);
        if ($st->rowCount() && $before && $before['stage'] !== $stage) {
            $mech = Db::pdo()->prepare('SELECT name FROM mechanics WHERE id=?'); $mech->execute([$before['mechanic_id']]);
            GarageService::addEvent($id, 'Etapa: ' . stage_label($stage), 'Atualizado pela oficina — o cliente já vê na área dele.', null, (string)($mech->fetchColumn() ?: 'Oficina'));
        }
        flash($st->rowCount() ? 'Etapa atualizada. O cliente já vê na área dele.' : 'Ordem não encontrada.', $st->rowCount() ? 'ok' : 'err');
        redirect('/painel/ordens');
    }
    public static function orderBudget(): void
    {
        try {
            FinanceService::setBudget((int)($_POST['id'] ?? 0), parse_brl((string)($_POST['budget'] ?? '')),
                FinanceService::parseItems((string)($_POST['items'] ?? '')));
            flash('Orçamento atualizado e enviado para aprovação do cliente.');
        } catch (\Throwable $e) { flash($e->getMessage(),'err'); }
        redirect('/painel/ordens');
    }
    public static function orderPayment(): void
    {
        try {
            FinanceService::addPayment((int)($_POST['id'] ?? 0), parse_brl((string)($_POST['amount'] ?? '')),
                (string)($_POST['method'] ?? 'Pix'), (string)($_POST['note'] ?? ''),
                trim((string)($_POST['idempotency_key'] ?? '')) ?: null);
            flash('Pagamento registrado no caixa.');
        } catch (\Throwable $e) { flash($e->getMessage(),'err'); }
        redirect('/painel/ordens');
    }
    public static function orderRefund(): void
    {
        try { FinanceService::refund((int)($_POST['id'] ?? 0), parse_brl((string)($_POST['amount'] ?? '')),
            (string)($_POST['method'] ?? 'Pix'), (string)($_POST['note'] ?? 'Estorno'));
            flash('Estorno registrado no caixa.'); }
        catch (\Throwable $e) { flash($e->getMessage(),'err'); }
        redirect('/painel/ordens');
    }
    public static function appointmentConvert(): void
    {
        try { $r = BookingService::convertToOrder((int)($_POST['id'] ?? 0));
            flash('Veículo recebido! Ordem ' . $r['code'] . ' criada — cliente acompanha com esse código.'); }
        catch (\Throwable $e) { flash($e->getMessage(),'err'); }
        redirect('/painel/agenda');
    }
    /** Mecânico publica atualização com foto — aparece na área do cliente e na garagem viva. */
    public static function orderEvent(): void
    {
        $id = (int)($_POST['id'] ?? 0);
        try {
            $photo = self::saveUpload('photo', 'ordem-' . $id);
            if (!$photo && !empty($_POST['photo_preset'])) {
                $preset = (string)$_POST['photo_preset'];
                if (in_array($preset, ['/assets/img/carro.webp','/assets/img/moto.webp','/assets/img/equipe.webp'], true)) $photo = $preset;
            }
            $ord = Db::pdo()->prepare('SELECT m.name FROM orders o LEFT JOIN mechanics m ON m.id=o.mechanic_id WHERE o.id=?');
            $ord->execute([$id]); $author = (string)($ord->fetchColumn() ?: 'Oficina');
            GarageService::addEvent($id, (string)($_POST['title'] ?? ''), (string)($_POST['note'] ?? ''), $photo, $author);
            flash('Atualização publicada. O cliente já vê com foto.');
        } catch (\Throwable $e) { flash($e->getMessage(), 'err'); }
        redirect('/painel/ordens');
    }
    public static function agenda(): void
    {
        $rows = Db::pdo()->query(
            "SELECT a.*,c.name customer,c.phone,s.name service,s.zone,m.name mechanic,o.code order_code FROM appointments a
             JOIN customers c ON c.id=a.customer_id JOIN services s ON s.id=a.service_id JOIN mechanics m ON m.id=a.mechanic_id LEFT JOIN orders o ON o.appointment_id=a.id
             WHERE a.date>=date('now','-7 days') ORDER BY a.date,a.start_time LIMIT 60")->fetchAll();
        self::page('agenda','Agenda',['rows'=>$rows]);
    }
    public static function appointmentStatus(): void
    {
        $status = (string)($_POST['status'] ?? '');
        if (!in_array($status,['confirmado','cancelado'],true)) { flash('Status inválido. Para concluir, recebe o veículo e converte em ordem.','err'); redirect('/painel/agenda'); }
        $st = Db::pdo()->prepare("UPDATE appointments SET status=? WHERE id=? AND status='confirmado'");
        $st->execute([$status,(int)($_POST['id'] ?? 0)]);
        flash($st->rowCount() ? 'Agendamento atualizado.' : 'Agendamento não encontrado ou já recebido/cancelado.', $st->rowCount() ? 'ok' : 'err');
        redirect('/painel/agenda');
    }
    public static function vehicles(): void
    {
        $rows = Db::pdo()->query('SELECT v.*,c.name customer,c.phone FROM vehicles v JOIN customers c ON c.id=v.customer_id ORDER BY v.id DESC')->fetchAll();
        self::page('vehicles','Veículos e clientes',['rows'=>$rows]);
    }
    public static function mechanics(): void
    {
        $rows = Db::pdo()->query(
            "SELECT m.*,(SELECT COUNT(*) FROM orders o WHERE o.mechanic_id=m.id AND o.stage NOT IN('entregue','cancelado')) open_orders FROM mechanics m ORDER BY m.id")->fetchAll();
        self::page('mechanics','Mecânicos',['rows'=>$rows]);
    }
    public static function parts(): void
    {
        $rows = Db::pdo()->query('SELECT * FROM parts ORDER BY (stock<=min_stock) DESC, zone,name')->fetchAll();
        self::page('parts','Estoque de peças',['rows'=>$rows]);
    }
    public static function partAdjust(): void
    {
        $id = (int)($_POST['id'] ?? 0); $qty = (int)($_POST['qty'] ?? 0);
        if ($qty === 0) { flash('Informe a quantidade.','err'); redirect('/painel/estoque'); }
        $pdo = Db::pdo(); $pdo->exec('BEGIN IMMEDIATE');
        try {
            $st = $pdo->prepare('SELECT stock FROM parts WHERE id=?'); $st->execute([$id]); $stock = $st->fetchColumn();
            if ($stock === false) throw new \RuntimeException('Peça não encontrada.');
            if ((int)$stock + $qty < 0) throw new \RuntimeException('Estoque não pode ficar negativo.');
            $pdo->prepare('UPDATE parts SET stock=stock+? WHERE id=?')->execute([$qty,$id]);
            $pdo->prepare('INSERT INTO stock_moves(part_id,qty,reason) VALUES(?,?,?)')->execute([$id,$qty,(string)($_POST['reason'] ?? 'Ajuste manual')]);
            $pdo->exec('COMMIT'); flash('Estoque atualizado.');
        } catch (\Throwable $e) { $pdo->exec('ROLLBACK'); flash($e->getMessage(),'err'); }
        redirect('/painel/estoque');
    }
    public static function cashflow(): void
    {
        $pdo = Db::pdo();
        $payments = $pdo->query('SELECT p.*,o.code FROM payments p JOIN orders o ON o.id=p.order_id ORDER BY p.paid_at DESC,p.id DESC LIMIT 40')->fetchAll();
        $expenses = $pdo->query('SELECT * FROM expenses ORDER BY paid_at DESC,id DESC LIMIT 40')->fetchAll();
        $refunds = $pdo->query('SELECT r.*,o.code FROM refunds r JOIN orders o ON o.id=r.order_id ORDER BY r.paid_at DESC,r.id DESC LIMIT 40')->fetchAll();
        self::page('cashflow','Fluxo de caixa',['fin'=>FinanceService::summary(),'payments'=>$payments,'expenses'=>$expenses,'refunds'=>$refunds]);
    }
    public static function expenseStore(): void
    {
        try { $cents = parse_brl((string)($_POST['amount'] ?? '')); } catch (\Throwable) { $cents = 0; }
        $desc = trim((string)($_POST['description'] ?? ''));
        if ($cents <= 0 || $desc === '') { flash('Preenche descrição e valor válido (ex.: 1.500,50).','err'); redirect('/painel/caixa'); }
        Db::pdo()->prepare('INSERT INTO expenses(description,category,amount_cents,paid_at) VALUES(?,?,?,?)')
            ->execute([$desc,(string)($_POST['category'] ?? 'Geral'),$cents,date('Y-m-d')]);
        flash('Despesa registrada.'); redirect('/painel/caixa');
    }
    public static function messages(): void
    {
        $status = (string)($_GET['status'] ?? '');
        if (in_array($status,['nova','lida','respondida','arquivada'],true)) {
            $st = Db::pdo()->prepare('SELECT * FROM contact_messages WHERE status=? ORDER BY id DESC'); $st->execute([$status]);
        } else $st = Db::pdo()->query('SELECT * FROM contact_messages ORDER BY id DESC');
        self::page('messages','Mensagens',['rows'=>$st->fetchAll(),'status'=>$status]);
    }
    public static function messageStatus(): void
    {
        $status = (string)($_POST['status'] ?? '');
        if (!in_array($status,['nova','lida','respondida','arquivada'],true)) { flash('Status inválido.','err'); redirect('/painel/mensagens'); }
        $st = Db::pdo()->prepare('UPDATE contact_messages SET status=? WHERE id=?'); $st->execute([$status,(int)($_POST['id'] ?? 0)]);
        flash($st->rowCount() ? 'Mensagem atualizada.' : 'Mensagem não encontrada.', $st->rowCount() ? 'ok' : 'err'); redirect('/painel/mensagens');
    }
}
