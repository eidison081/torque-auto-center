<?php $tabs=['/painel'=>'Dashboard','/painel/ordens'=>'Ordens','/painel/agenda'=>'Agenda','/painel/veiculos'=>'Veículos','/painel/mecanicos'=>'Mecânicos','/painel/estoque'=>'Estoque','/painel/caixa'=>'Caixa','/painel/mensagens'=>'Mensagens','/painel/mercado'=>'Mercado','/painel/inteligencia'=>'Inteligência']; $cur=parse_url($_SERVER['REQUEST_URI']??'/painel',PHP_URL_PATH); ?>
<section><div class="wrap">
<p class="eyebrow">Painel da oficina · sem senha para avaliação</p>
<h2 style="font-size:clamp(34px,5vw,54px)"><?= e($title) ?></h2>
<nav class="admin-nav" aria-label="Painel da oficina"><?php foreach($tabs as $u=>$l): ?><a class="<?= $cur===$u?'on':'' ?>" href="<?= $u ?>"<?= $cur===$u?' aria-current="page"':'' ?>><?= $l ?></a><?php endforeach; ?></nav>

<?php $low=array_filter($rows,fn($p)=>(int)$p['stock']<=(int)$p['min_stock']); if($low): ?>
<div class="flash err"><strong>Alerta de estoque baixo:</strong> <?= e(implode(', ',array_column($low,'name'))) ?></div><?php endif; ?>
<div class="table-wrap panel"><table><tr><th>SKU</th><th>Peça</th><th>Zona</th><th>Estoque</th><th>Mínimo</th><th>Ajuste</th></tr>
<?php foreach($rows as $p): $isLow=(int)$p['stock']<=(int)$p['min_stock']; ?>
<tr><td><?= e($p['sku']) ?></td><td><?= e($p['name']) ?></td><td><?= e($p['zone']) ?></td>
<td><span class="badge <?= $isLow?'bad':'ok' ?>"><?= (int)$p['stock'] ?><?= $isLow?' · baixo':'' ?></span></td><td><?= (int)$p['min_stock'] ?></td>
<td><form method="post" action="/painel/estoque/ajuste"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
<input name="qty" type="number" placeholder="+/-" style="width:80px;padding:7px">
<input name="reason" placeholder="Motivo" style="width:130px;padding:7px"> <button class="btn small ghost">Ajustar</button></form></td></tr>
<?php endforeach; ?></table></div>
</div></section>
