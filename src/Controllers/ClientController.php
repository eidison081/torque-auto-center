<?php
declare(strict_types=1);
namespace Torque\Controllers;
use Torque\Core\Db;
use Torque\Services\{FinanceService, GarageService, ExtrasService};

final class ClientController
{
    private static function orderByCodePhone(string $code, string $phone): ?array
    {
        $st = Db::pdo()->prepare(
            'SELECT o.*,c.name customer_name,c.phone,v.brand,v.model,v.year,v.plate,v.zone,v.km,s.name service_name,m.name mechanic_name
             FROM orders o JOIN customers c ON c.id=o.customer_id JOIN vehicles v ON v.id=o.vehicle_id
             LEFT JOIN services s ON s.id=o.service_id LEFT JOIN mechanics m ON m.id=o.mechanic_id
             WHERE o.code=? AND c.phone=?');
        $st->execute([strtoupper(trim($code)), digits($phone)]);
        return $st->fetch() ?: null;
    }
    public static function index(): void
    {
        $order = null;
        if (!empty($_SESSION['client_order'])) {
            [$code,$phone] = $_SESSION['client_order'];
            $order = self::orderByCodePhone($code,$phone);
        }
        $items = $payments = $events = []; $checklist = []; $warranty = null; $club = null; $signature = null; $queue = null;
        if ($order) {
            $st = Db::pdo()->prepare('SELECT * FROM order_items WHERE order_id=?'); $st->execute([$order['id']]); $items = $st->fetchAll();
            $st = Db::pdo()->prepare('SELECT * FROM payments WHERE order_id=? ORDER BY paid_at,id'); $st->execute([$order['id']]); $payments = $st->fetchAll();
            $events = GarageService::eventsFor((int)$order['id']);
            $checklist = ExtrasService::checklistFor((int)$order['id']);
            $warranty = ExtrasService::warrantyFor((int)$order['id']);
            $club = ExtrasService::clubForCustomer((int)$order['customer_id']);
            $signature = ExtrasService::signatureFor((int)$order['id']);
            foreach (ExtrasService::liftQueue() as $q) if ($q['code'] === $order['code']) $queue = $q;
        }
        ob_start(); require dirname(__DIR__,2) . '/views/client/index.php'; $content = ob_get_clean();
        SiteController::render('Acompanhar meu veículo', $content);
    }
    public static function login(): void
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        if (!rate_limit('client:' . $ip . ':' . strtoupper(trim((string)($_POST['code'] ?? ''))), 10, 900)) {
            flash('Muitas tentativas. Espera um pouco e tenta de novo.', 'err'); redirect('/acompanhar');
        }
        $order = self::orderByCodePhone((string)($_POST['code'] ?? ''), (string)($_POST['phone'] ?? ''));
        if (!$order) { flash('Código ou telefone não conferem.', 'err'); redirect('/acompanhar'); }
        $_SESSION['client_order'] = [$order['code'], digits((string)$_POST['phone'])];
        redirect('/acompanhar');
    }
    public static function demo(): void
    {
        $cfg = require dirname(__DIR__,2) . '/config.php';
        $_SESSION['client_order'] = [$cfg['demo_code'], $cfg['demo_phone']];
        redirect('/acompanhar');
    }
    public static function logout(): void { unset($_SESSION['client_order']); redirect('/acompanhar'); }
    public static function approve(): void
    {
        if (empty($_SESSION['client_order'])) redirect('/acompanhar');
        [$code,$phone] = $_SESSION['client_order'];
        $order = self::orderByCodePhone($code,$phone);
        if (!$order) redirect('/acompanhar');
        if ((int)$order['budget_cents'] <= 0) { flash('Orçamento ainda não foi fechado pela oficina.', 'err'); redirect('/acompanhar'); }
        Db::pdo()->prepare('UPDATE orders SET budget_approved=1,updated_at=CURRENT_TIMESTAMP WHERE id=?')->execute([$order['id']]);
        GarageService::addEvent((int)$order['id'], 'Orçamento aprovado pelo cliente', 'Aprovação registrada pelo celular, na área do cliente.', null, 'Cliente');
        flash('Orçamento aprovado. A oficina já pode seguir com o serviço.');
        redirect('/acompanhar');
    }
    /** Polling da área do cliente: etapa/eventos novos sem recarregar. */
    public static function statusApi(): void
    {
        header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
        if (empty($_SESSION['client_order'])) { http_response_code(403); echo json_encode(['error'=>'sem sessão']); return; }
        [$code,$phone] = $_SESSION['client_order'];
        $order = self::orderByCodePhone($code,$phone);
        if (!$order) { http_response_code(404); echo json_encode(['error'=>'não encontrado']); return; }
        $events = GarageService::eventsFor((int)$order['id']);
        echo json_encode(['stage'=>$order['stage'],'stage_label'=>stage_label($order['stage']),
            'progress'=>GarageService::progress($order['stage']),
            'budget_approved'=>(int)$order['budget_approved'],
            'events_count'=>count($events),'last_event'=>$events[0] ?? null], JSON_UNESCAPED_UNICODE);
    }
    private static function sessionOrder(): ?array
    {
        if (empty($_SESSION['client_order'])) return null;
        [$code,$phone] = $_SESSION['client_order'];
        return self::orderByCodePhone($code,$phone);
    }
    public static function review(): void
    {
        $order = self::sessionOrder(); if (!$order) redirect('/acompanhar');
        try { ExtrasService::addReview((int)$order['id'], (int)($_POST['stars'] ?? 0), (string)($_POST['comment'] ?? ''));
            flash('Avaliação registrada. Obrigado!'); }
        catch (\Throwable $e) { flash($e->getMessage(),'err'); }
        redirect('/acompanhar');
    }
    public static function kmReminder(): void
    {
        $order = self::sessionOrder(); if (!$order) redirect('/acompanhar');
        try { $r = ExtrasService::kmReminder((int)$order['vehicle_id'], (int)($_POST['current_km'] ?? 0),
            (int)($_POST['every_km'] ?? 5000), (string)$order['phone']);
            flash('Lembrete ligado: próxima revisão aos ' . number_format($r['next_km'],0,',','.') . ' km.'); }
        catch (\Throwable $e) { flash($e->getMessage(),'err'); }
        redirect('/acompanhar');
    }
    public static function sign(): void
    {
        $order = self::sessionOrder(); if (!$order) redirect('/acompanhar');
        try { ExtrasService::signApproval((int)$order['id'], (string)($_POST['name'] ?? ''), (string)($_POST['signature'] ?? ''));
            Db::pdo()->prepare('UPDATE orders SET budget_approved=1 WHERE id=?')->execute([$order['id']]);
            GarageService::addEvent((int)$order['id'],'Orçamento assinado pelo cliente','Assinatura digital registrada na área do cliente.',null,'Cliente');
            flash('Assinado e aprovado. A oficina segue com o serviço.'); }
        catch (\Throwable $e) { flash($e->getMessage(),'err'); }
        redirect('/acompanhar');
    }
    /** PDF real do histórico (gerado na mão, sem biblioteca). */
    public static function historyPdf(): void
    {
        $order = self::sessionOrder();
        if (!$order) { http_response_code(403); echo 'Acesso negado'; return; }
        $events = GarageService::eventsFor((int)$order['id']);
        $itemsSt = Db::pdo()->prepare('SELECT * FROM order_items WHERE order_id=?'); $itemsSt->execute([$order['id']]);
        $lines = ['TORQUE AUTO CENTER - Historico do veiculo (demonstracao ficticia)',
            'Ordem: '.$order['code'].'  Veiculo: '.$order['brand'].' '.$order['model'].' '.($order['year']??''),
            'Etapa: '.stage_label($order['stage']).'  Orcamento: '.money((int)$order['budget_cents']),'','Itens:'];
        foreach ($itemsSt->fetchAll() as $it) $lines[] = '- '.$it['description'].' x'.$it['qty'].'  '.money((int)$it['amount_cents']);
        $lines[] = ''; $lines[] = 'Atualizacoes da bancada:';
        foreach (array_reverse($events) as $ev) $lines[] = '- '.date('d/m/Y H:i',strtotime($ev['created_at'])).' '.$ev['title'];
        $w = ExtrasService::warrantyFor((int)$order['id']);
        if ($w) { $lines[]=''; $lines[]='Garantia '.$w['code'].' valida ate '.date('d/m/Y',strtotime($w['valid_until'])); }
        $esc = fn($t)=>str_replace(['\\','(',')'],['\\\\','\\(','\\)'], iconv('UTF-8','ISO-8859-1//TRANSLIT',$t) ?: $t);
        $content = "BT /F1 16 Tf 50 800 Td "; $first=true;
        foreach ($lines as $i=>$line) { $content .= ($first?'':'0 -20 Td ') . '/F1 '.($i===0?16:11).' Tf ('.$esc($line).') Tj '; $first=false; }
        $content .= 'ET';
        $objs = [];
        $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objs[2] = '<< /Type /Pages /Kids [3 0 R] /Count 1 >>';
        $objs[3] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>';
        $objs[4] = '<< /Length '.strlen($content).' >>'."\nstream\n".$content."\nendstream";
        $objs[5] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
        $pdf = "%PDF-1.4\n"; $offsets = [];
        foreach ($objs as $n=>$body) { $offsets[$n]=strlen($pdf); $pdf .= "$n 0 obj\n$body\nendobj\n"; }
        $xref = strlen($pdf); $pdf .= "xref\n0 6\n0000000000 65535 f \n";
        for ($n=1;$n<=5;$n++) $pdf .= str_pad((string)$offsets[$n],10,'0',STR_PAD_LEFT)." 00000 n \n";
        $pdf .= "trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n$xref\n%%EOF";
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="torque-historico-'.$order['code'].'.pdf"');
        echo $pdf;
    }
    public static function ics(): void
    {
        if (empty($_SESSION['client_order'])) { http_response_code(403); echo 'Acesso negado'; return; }
        [$code,$phone] = $_SESSION['client_order'];
        $order = self::orderByCodePhone($code,$phone);
        if (!$order) { http_response_code(404); echo 'Não encontrado'; return; }
        header('Content-Type: text/calendar; charset=utf-8');
        header('Content-Disposition: attachment; filename="torque-' . $order['code'] . '.ics"');
        $dt = date('Ymd\THis', strtotime('+1 day 09:00'));
        echo "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Torque Auto Center//Demo//PT-BR\r\nBEGIN:VEVENT\r\nUID:{$order['code']}@torque.demo\r\nDTSTAMP:" . gmdate('Ymd\THis\Z') . "\r\nDTSTART:$dt\r\nSUMMARY:Torque Auto Center — {$order['code']}\r\nDESCRIPTION:Etapa atual: " . stage_label($order['stage']) . "\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
    }
}
