<?php
declare(strict_types=1);
namespace Torque\Controllers;
use Torque\Core\Db;
use Torque\Services\{FinanceService, GarageService, ExtrasService, MarketService};

final class AdminController
{
    private static function page(string $tab, string $title, array $data = []): void
    {
        extract($data);
        ob_start(); require dirname(__DIR__,2) . '/views/admin/' . $tab . '.php'; $content = ob_get_clean();
        SiteController::render($title, $content);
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
        self::page('dashboard','Painel da oficina',['k'=>$k,'fin'=>$fin,'byStage'=>$byStage,'months'=>$months,'next'=>$next->fetchAll()]);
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
        try { ExtrasService::toggleChecklist((int)($_POST['id'] ?? 0)); flash('Checklist atualizado.'); }
        catch (\Throwable $e) { flash($e->getMessage(),'err'); }
        redirect('/painel/ordens');
    }
    public static function orders(): void
    {
        $rows = Db::pdo()->query(
            'SELECT o.*,c.name customer,c.phone,v.brand,v.model,v.plate,s.name service,m.name mechanic,
             (SELECT COALESCE(SUM(amount_cents),0) FROM payments p WHERE p.order_id=o.id) paid
             FROM orders o JOIN customers c ON c.id=o.customer_id JOIN vehicles v ON v.id=o.vehicle_id
             LEFT JOIN services s ON s.id=o.service_id LEFT JOIN mechanics m ON m.id=o.mechanic_id ORDER BY o.id DESC')->fetchAll();
        self::page('orders','Ordens de serviço',['rows'=>$rows]);
    }
    public static function orderStage(): void
    {
        $id = (int)($_POST['id'] ?? 0); $stage = (string)($_POST['stage'] ?? '');
        $valid = ['recebido','diagnostico','aguardando_peca','em_servico','pronto','entregue','cancelado'];
        if (!in_array($stage,$valid,true)) { flash('Etapa inválida.','err'); redirect('/painel/ordens'); }
        $cur = Db::pdo()->prepare('SELECT stage,mechanic_id FROM orders WHERE id=?'); $cur->execute([$id]); $before = $cur->fetch();
        $st = Db::pdo()->prepare('UPDATE orders SET stage=?,updated_at=CURRENT_TIMESTAMP WHERE id=?'); $st->execute([$stage,$id]);
        if ($st->rowCount() && $before && $before['stage'] !== $stage) {
            $mech = Db::pdo()->prepare('SELECT name FROM mechanics WHERE id=?'); $mech->execute([$before['mechanic_id']]);
            GarageService::addEvent($id, 'Etapa: ' . stage_label($stage), 'Atualizado pela oficina — o cliente já vê na área dele.', null, (string)($mech->fetchColumn() ?: 'Oficina'));
        }
        flash($st->rowCount() ? 'Etapa atualizada. O cliente já vê na área dele.' : 'Ordem não encontrada.', $st->rowCount() ? 'ok' : 'err');
        redirect('/painel/ordens');
    }
    public static function orderBudget(): void
    {
        $id = (int)($_POST['id'] ?? 0);
        $cents = (int)round(((float)str_replace(',','.',(string)($_POST['budget'] ?? '0'))) * 100);
        if ($cents < 0) { flash('Orçamento inválido.','err'); redirect('/painel/ordens'); }
        $paid = FinanceService::paidForOrder($id);
        if ($cents < $paid) { flash('Orçamento menor que o já pago.','err'); redirect('/painel/ordens'); }
        Db::pdo()->prepare('UPDATE orders SET budget_cents=?,budget_approved=0,updated_at=CURRENT_TIMESTAMP WHERE id=?')->execute([$cents,$id]);
        flash('Orçamento atualizado e enviado para aprovação do cliente.');
        redirect('/painel/ordens');
    }
    public static function orderPayment(): void
    {
        try {
            $cents = (int)round(((float)str_replace(',','.',(string)($_POST['amount'] ?? '0'))) * 100);
            FinanceService::addPayment((int)($_POST['id'] ?? 0), $cents, (string)($_POST['method'] ?? 'Pix'), (string)($_POST['note'] ?? ''));
            flash('Pagamento registrado no caixa.');
        } catch (\Throwable $e) { flash($e->getMessage(),'err'); }
        redirect('/painel/ordens');
    }
    /** Mecânico publica atualização com foto — aparece na área do cliente e na garagem viva. */
    public static function orderEvent(): void
    {
        $id = (int)($_POST['id'] ?? 0);
        try {
            $photo = null;
            if (!empty($_FILES['photo']['tmp_name']) && ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                if ((int)$_FILES['photo']['size'] > 4 * 1024 * 1024) throw new \RuntimeException('Foto acima de 4 MB.');
                $mime = mime_content_type($_FILES['photo']['tmp_name']);
                $ext = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime] ?? null;
                if (!$ext) throw new \RuntimeException('Envia foto JPG, PNG ou WebP.');
                $dir = dirname(__DIR__,2) . '/public/assets/img/uploads';
                if (!is_dir($dir)) mkdir($dir, 0775, true);
                $name = 'ordem-' . $id . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
                if (!move_uploaded_file($_FILES['photo']['tmp_name'], $dir . '/' . $name)) throw new \RuntimeException('Não consegui salvar a foto.');
                $photo = '/assets/img/uploads/' . $name;
            } elseif (!empty($_POST['photo_preset'])) {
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
            "SELECT a.*,c.name customer,c.phone,s.name service,s.zone,m.name mechanic FROM appointments a
             JOIN customers c ON c.id=a.customer_id JOIN services s ON s.id=a.service_id JOIN mechanics m ON m.id=a.mechanic_id
             WHERE a.date>=date('now','-1 day') ORDER BY a.date,a.start_time LIMIT 60")->fetchAll();
        self::page('agenda','Agenda',['rows'=>$rows]);
    }
    public static function appointmentStatus(): void
    {
        $status = (string)($_POST['status'] ?? '');
        if (!in_array($status,['confirmado','cancelado','concluido'],true)) { flash('Status inválido.','err'); redirect('/painel/agenda'); }
        Db::pdo()->prepare('UPDATE appointments SET status=? WHERE id=?')->execute([$status,(int)($_POST['id'] ?? 0)]);
        flash('Agendamento atualizado.'); redirect('/painel/agenda');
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
        self::page('cashflow','Fluxo de caixa',['fin'=>FinanceService::summary(),'payments'=>$payments,'expenses'=>$expenses]);
    }
    public static function expenseStore(): void
    {
        $cents = (int)round(((float)str_replace(',','.',(string)($_POST['amount'] ?? '0'))) * 100);
        $desc = trim((string)($_POST['description'] ?? ''));
        if ($cents <= 0 || $desc === '') { flash('Preenche descrição e valor.','err'); redirect('/painel/caixa'); }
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
        Db::pdo()->prepare('UPDATE contact_messages SET status=? WHERE id=?')->execute([$status,(int)($_POST['id'] ?? 0)]);
        flash('Mensagem atualizada.'); redirect('/painel/mensagens');
    }
}
