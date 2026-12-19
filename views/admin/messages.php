<?php $tabs=['/painel'=>'Dashboard','/painel/ordens'=>'Ordens','/painel/agenda'=>'Agenda','/painel/veiculos'=>'Veículos','/painel/mecanicos'=>'Mecânicos','/painel/estoque'=>'Estoque','/painel/caixa'=>'Caixa','/painel/mensagens'=>'Mensagens','/painel/mercado'=>'Mercado','/painel/inteligencia'=>'Inteligência']; $cur=parse_url($_SERVER['REQUEST_URI']??'/painel',PHP_URL_PATH); ?>
<section><div class="wrap">
<p class="eyebrow">Painel da oficina · sem senha para avaliação</p>
<h2 style="font-size:clamp(34px,5vw,54px)"><?= e($title) ?></h2>
<nav class="admin-nav" aria-label="Painel da oficina"><?php foreach($tabs as $u=>$l): ?><a class="<?= $cur===$u?'on':'' ?>" href="<?= $u ?>"<?= $cur===$u?' aria-current="page"':'' ?>><?= $l ?></a><?php endforeach; ?></nav>

<div class="admin-nav"><?php foreach([''=>'Todas','nova'=>'Novas','lida'=>'Lidas','respondida'=>'Respondidas','arquivada'=>'Arquivadas'] as $s=>$l): ?>
<a class="<?= $status===$s?'on':'' ?>" href="/painel/mensagens<?= $s?'?status='.$s:'' ?>"><?= $l ?></a><?php endforeach; ?></div>
<div class="grid"><?php foreach($rows as $m): ?><article class="card">
<span class="badge <?= $m['status']==='nova'?'fire':'ok' ?>"><?= e($m['status']) ?></span>
<h3><?= e($m['name']) ?></h3><p><?= e($m['email']) ?><?= $m['phone']?' · '.e(phone_mask($m['phone'])):'' ?><br><?= e($m['created_at']) ?></p>
<p><?= nl2br(e($m['message'])) ?></p>
<form method="post" action="/painel/mensagens/status"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
<select name="status" style="width:auto;padding:8px"><?php foreach(['nova','lida','respondida','arquivada'] as $s): ?><option <?= $m['status']===$s?'selected':'' ?>><?= $s ?></option><?php endforeach; ?></select>
<button class="btn small ghost">Atualizar</button></form></article><?php endforeach; ?>
<?php if(!$rows): ?><p>Nenhuma mensagem.</p><?php endif; ?></div>
</div></section>
