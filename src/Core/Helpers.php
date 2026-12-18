<?php
declare(strict_types=1);
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function money(int $cents): string { return 'R$ ' . number_format($cents / 100, 2, ',', '.'); }
function digits(string $s): string { return preg_replace('/\D+/', '', $s) ?? ''; }
function phone_mask(string $p): string { $d = digits($p); return strlen($d) >= 4 ? '****-' . substr($d, -4) : '****'; }
function stage_label(string $s): string {
    return ['recebido'=>'Recebido','diagnostico'=>'Em diagnóstico','aguardando_peca'=>'Aguardando peça','em_servico'=>'Em serviço','pronto'=>'Pronto para retirar','entregue'=>'Entregue','cancelado'=>'Cancelado'][$s] ?? $s;
}
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">'; }
function csrf_ok(): bool { return isset($_POST['_csrf'], $_SESSION['csrf']) && hash_equals($_SESSION['csrf'], (string)$_POST['_csrf']); }
function flash(string $msg, string $type = 'ok'): void { $_SESSION['flash'] = [$type, $msg]; }
function take_flash(): ?array { $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $f; }
function redirect(string $path): never { header('Location: ' . $path); exit; }
function rate_limit(string $bucket, int $max, int $windowSeconds): bool
{
    $pdo = \Torque\Core\Db::pdo(); $now = time(); $key = hash('sha256', $bucket);
    $pdo->exec('BEGIN IMMEDIATE');
    try {
        $st = $pdo->prepare('SELECT count,window_start FROM rate_limits WHERE bucket=?'); $st->execute([$key]); $row = $st->fetch();
        if (!$row || $now - (int)$row['window_start'] >= $windowSeconds) {
            $pdo->prepare('INSERT INTO rate_limits(bucket,count,window_start) VALUES(?,1,?) ON CONFLICT(bucket) DO UPDATE SET count=1,window_start=excluded.window_start')->execute([$key,$now]);
            $pdo->exec('COMMIT'); return true;
        }
        if ((int)$row['count'] >= $max) { $pdo->exec('COMMIT'); return false; }
        $pdo->prepare('UPDATE rate_limits SET count=count+1 WHERE bucket=?')->execute([$key]);
        $pdo->exec('COMMIT'); return true;
    } catch (\Throwable $ex) { $pdo->exec('ROLLBACK'); throw $ex; }
}
