<?php $tabs=['/painel'=>'Dashboard','/painel/ordens'=>'Ordens','/painel/agenda'=>'Agenda','/painel/veiculos'=>'Veículos','/painel/mecanicos'=>'Mecânicos','/painel/estoque'=>'Estoque','/painel/caixa'=>'Caixa','/painel/mensagens'=>'Mensagens','/painel/mercado'=>'Mercado','/painel/inteligencia'=>'Inteligência']; $cur=parse_url($_SERVER['REQUEST_URI']??'/painel',PHP_URL_PATH); ?>
<section><div class="wrap">
<p class="eyebrow">Painel da oficina · sem senha para avaliação</p>
<h2 style="font-size:clamp(34px,5vw,54px)"><?= e($title) ?></h2>
<nav class="admin-nav" aria-label="Painel da oficina"><?php foreach($tabs as $u=>$l): ?><a class="<?= $cur===$u?'on':'' ?>" href="<?= $u ?>"<?= $cur===$u?' aria-current="page"':'' ?>><?= $l ?></a><?php endforeach; ?></nav>

<div class="table-wrap panel"><table><tr><th>Cliente</th><th>Telefone</th><th>Zona</th><th>Veículo</th><th>Placa</th><th>Km</th></tr>
<?php foreach($rows as $v): ?><tr><td><?= e($v['customer']) ?></td><td><?= e(phone_mask($v['phone'])) ?></td>
<td><span class="badge fire"><?= $v['zone']==='carro'?'CAR':'MOTO' ?></span></td><td><?= e($v['brand'].' '.$v['model']) ?> <?= $v['year']?'· '.e($v['year']):'' ?></td>
<td><?= e($v['plate']??'—') ?></td><td><?= $v['km']?number_format((int)$v['km'],0,',','.'):'—' ?></td></tr><?php endforeach; ?></table></div>
</div></section>
