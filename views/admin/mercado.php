<?php /** Painel: ofertas de compra, reservas de peças e trocas da base. */ ?>
<?php $tabs=['/painel'=>'Dashboard','/painel/ordens'=>'Ordens','/painel/agenda'=>'Agenda','/painel/veiculos'=>'Veículos','/painel/mecanicos'=>'Mecânicos','/painel/estoque'=>'Estoque','/painel/caixa'=>'Caixa','/painel/mensagens'=>'Mensagens','/painel/mercado'=>'Mercado','/painel/inteligencia'=>'Inteligência']; $cur=parse_url($_SERVER['REQUEST_URI']??'/painel',PHP_URL_PATH); ?>
<section><div class="wrap">
<p class="eyebrow">Painel da oficina · sem senha para avaliação</p>
<nav class="admin-nav" aria-label="Painel da oficina"><?php foreach($tabs as $u=>$l): ?><a class="<?= $cur===$u?'on':'' ?>" href="<?= $u ?>"<?= $cur===$u?' aria-current="page"':'' ?>><?= $l ?></a><?php endforeach; ?></nav>
<p class="eyebrow">Painel · mercado Torque</p>
<h2 class="big-title">COMPRA, PEÇA<br>E TROCA.</h2>
<p style="color:var(--mut)"><a href="/painel">← Painel</a> · Telefones mascarados nesta lista.</p>

<h3>Compramos seu veículo — ofertas</h3>
<div class="check-grid">
<?php foreach ($board['offers'] as $o): ?>
<article class="panel"><p class="eyebrow"><?= e($o['code']) ?> · <?= e($o['status']) ?></p>
<h3><?= e($o['brand']) ?> <?= e($o['model']) ?> <?= (int)$o['year'] ?></h3>
<p style="color:var(--mut)"><?= e($o['name']) ?> · <?= phone_mask($o['phone']) ?> · <?= number_format((int)$o['km'],0,',','.') ?> km · <?= e($o['condition']) ?><br>
Faixa: <strong><?= money((int)$o['estimate_min_cents']) ?> – <?= money((int)$o['estimate_max_cents']) ?></strong>
<?= $o['asking_cents'] ? '<br>Pedido: ' . money((int)$o['asking_cents']) : '' ?></p>
<form method="post" action="/painel/mercado/status"><?= csrf_field() ?><input type="hidden" name="kind" value="offer"><input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
<select name="status"><?php foreach (['nova','avaliando','proposta','comprado','recusado'] as $s): ?><option <?= $o['status']===$s?'selected':'' ?>><?= $s ?></option><?php endforeach; ?></select>
<button class="btn small">Salvar</button></form></article>
<?php endforeach; ?><?php if (!$board['offers']): ?><p style="color:var(--mut)">Nenhuma oferta ainda.</p><?php endif; ?>
</div>

<h3 style="margin-top:34px">Reservas de peças</h3>
<div class="check-grid">
<?php foreach ($board['requests'] as $r): ?>
<article class="panel"><p class="eyebrow"><?= e($r['code']) ?> · <?= e($r['status']) ?></p>
<h3><?= e($r['part_name']) ?> × <?= (int)$r['qty'] ?></h3>
<p style="color:var(--mut)"><?= e($r['sku']) ?> · <?= e($r['name']) ?> · <?= phone_mask($r['phone']) ?></p>
<form method="post" action="/painel/mercado/status"><?= csrf_field() ?><input type="hidden" name="kind" value="request"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
<select name="status"><?php foreach (['reservada','retirada','cancelada'] as $s): ?><option <?= $r['status']===$s?'selected':'' ?>><?= $s ?></option><?php endforeach; ?></select>
<button class="btn small">Salvar</button></form></article>
<?php endforeach; ?><?php if (!$board['requests']): ?><p style="color:var(--mut)">Nenhuma reserva ainda.</p><?php endif; ?>
</div>

<h3 style="margin-top:34px">Troca da base — peça velha por desconto</h3>
<div class="check-grid">
<?php foreach ($board['tradeins'] as $t): ?>
<article class="panel"><p class="eyebrow"><?= e($t['code']) ?> · <?= e($t['status']) ?></p>
<h3>−<?= (int)$t['discount_pct'] ?>% · <?= money((int)$t['credit_cents']) ?></h3>
<p style="color:var(--mut)"><?= e($t['category']) ?> (<?= e($t['condition']) ?>)<?= $t['part_name'] ? ' → ' . e($t['part_name']) : '' ?><br><?= e($t['name']) ?> · <?= phone_mask($t['phone']) ?></p>
<form method="post" action="/painel/mercado/status"><?= csrf_field() ?><input type="hidden" name="kind" value="tradein"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
<select name="status"><?php foreach (['nova','aprovada','recebida','recusada'] as $s): ?><option <?= $t['status']===$s?'selected':'' ?>><?= $s ?></option><?php endforeach; ?></select>
<button class="btn small">Salvar</button></form></article>
<?php endforeach; ?><?php if (!$board['tradeins']): ?><p style="color:var(--mut)">Nenhuma troca ainda.</p><?php endif; ?>
</div>
</div></section>
