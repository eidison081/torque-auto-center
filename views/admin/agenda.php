<?php $tabs=['/painel'=>'Dashboard','/painel/ordens'=>'Ordens','/painel/agenda'=>'Agenda','/painel/veiculos'=>'Veículos','/painel/mecanicos'=>'Mecânicos','/painel/estoque'=>'Estoque','/painel/caixa'=>'Caixa','/painel/mensagens'=>'Mensagens','/painel/mercado'=>'Mercado','/painel/inteligencia'=>'Inteligência']; $cur=parse_url($_SERVER['REQUEST_URI']??'/painel',PHP_URL_PATH); ?>
<section><div class="wrap">
<p class="eyebrow">Painel da oficina · sem senha para avaliação</p>
<h2 style="font-size:clamp(34px,5vw,54px)"><?= e($title) ?></h2>
<nav class="admin-nav" aria-label="Painel da oficina"><?php foreach($tabs as $u=>$l): ?><a class="<?= $cur===$u?'on':'' ?>" href="<?= $u ?>"<?= $cur===$u?' aria-current="page"':'' ?>><?= $l ?></a><?php endforeach; ?></nav>

<div class="table-wrap panel"><table><tr><th>Data</th><th>Cliente</th><th>Zona / serviço</th><th>Mecânico</th><th>Status</th><th></th></tr>
<?php foreach($rows as $a): ?><tr><td><?= date('d/m/Y',strtotime($a['date'])) ?><br><?= e($a['start_time']) ?>–<?= e($a['end_time']) ?></td>
<td><?= e($a['customer']) ?><br><small><?= e(phone_mask($a['phone'])) ?></small></td>
<td><span class="badge fire"><?= $a['zone']==='carro'?'CAR':'MOTO' ?></span> <?= e($a['service']) ?></td><td><?= e($a['mechanic']) ?></td>
<td><span class="badge <?= $a['status']==='cancelado'?'bad':'ok' ?>"><?= e($a['status']) ?></span></td>
<td><?php $orderId=$a['order_id']??$a['converted_order_id']??null; $orderCode=$a['order_code']??$a['converted_order_code']??null; ?>
<?php if($orderCode): ?><span class="badge ok">Ordem <?= e($orderCode) ?></span>
<?php elseif($orderId): ?><span class="badge ok">Ordem #<?= (int)$orderId ?></span>
<?php elseif($a['status']==='confirmado'): ?><form class="inline" method="post" action="/painel/agenda/converter"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><button class="btn small">Converter em ordem</button></form>
<?php endif; ?>
<?php foreach(['concluido'=>'Concluir','cancelado'=>'Cancelar'] as $st=>$l): if($a['status']!==$st): ?>
<form class="inline" method="post" action="/painel/agenda/status"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><input type="hidden" name="status" value="<?= $st ?>"><button class="btn small ghost"><?= $l ?></button></form>
<?php endif; endforeach; ?></td></tr><?php endforeach; ?></table></div>
</div></section>
