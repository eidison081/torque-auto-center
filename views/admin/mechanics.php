<?php $tabs=['/painel'=>'Dashboard','/painel/ordens'=>'Ordens','/painel/agenda'=>'Agenda','/painel/veiculos'=>'Veículos','/painel/mecanicos'=>'Mecânicos','/painel/estoque'=>'Estoque','/painel/caixa'=>'Caixa','/painel/mensagens'=>'Mensagens','/painel/mercado'=>'Mercado','/painel/inteligencia'=>'Inteligência']; $cur=parse_url($_SERVER['REQUEST_URI']??'/painel',PHP_URL_PATH); ?>
<section><div class="wrap">
<p class="eyebrow">Painel da oficina · sem senha para avaliação</p>
<h2 style="font-size:clamp(34px,5vw,54px)"><?= e($title) ?></h2>
<nav class="admin-nav" aria-label="Painel da oficina"><?php foreach($tabs as $u=>$l): ?><a class="<?= $cur===$u?'on':'' ?>" href="<?= $u ?>"<?= $cur===$u?' aria-current="page"':'' ?>><?= $l ?></a><?php endforeach; ?></nav>

<div class="grid"><?php foreach($rows as $m): ?><article class="card">
<span class="pill fire"><?= $m['zone']==='ambos'?'Carro + Moto':($m['zone']==='carro'?'Car Zone':'Moto Zone') ?></span>
<h3><?= e($m['name']) ?></h3><p><?= e($m['role']) ?></p>
<p>Especialidades: <?= e(str_replace(',',', ',$m['skills'])) ?><br>Expediente: <?= e($m['start_time']) ?>–<?= e($m['end_time']) ?> (pausa <?= e($m['lunch_start']) ?>–<?= e($m['lunch_end']) ?>)<br>
<strong><?= (int)$m['open_orders'] ?> ordens abertas</strong></p></article><?php endforeach; ?></div>
</div></section>
