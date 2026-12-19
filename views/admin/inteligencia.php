<?php $tabs=['/painel'=>'Dashboard','/painel/ordens'=>'Ordens','/painel/agenda'=>'Agenda','/painel/veiculos'=>'Veículos','/painel/mecanicos'=>'Mecânicos','/painel/estoque'=>'Estoque','/painel/caixa'=>'Caixa','/painel/mensagens'=>'Mensagens','/painel/mercado'=>'Mercado','/painel/inteligencia'=>'Inteligência']; $cur=parse_url($_SERVER['REQUEST_URI']??'/painel',PHP_URL_PATH); ?>
<section><div class="wrap">
<nav class="admin-nav" aria-label="Painel da oficina"><?php foreach($tabs as $u=>$l): ?><a class="<?= $cur===$u?'on':'' ?>" href="<?= $u ?>"<?= $cur===$u?' aria-current="page"':'' ?>><?= $l ?></a><?php endforeach; ?></nav>
<p class="eyebrow">Painel · inteligência da oficina</p>
<h2 style="font-size:clamp(36px,6vw,60px)">Ranking, previsão e estoque preditivo</h2>

<h3 style="margin-top:30px">🏆 Ranking de mecânicos</h3>
<div class="table-wrap"><table><tr><th>#</th><th>Mecânico</th><th>Entregues</th><th>Abertas</th><th>Avaliação</th></tr>
<?php foreach ($ranking as $i=>$m): ?>
<tr><td><?= $i+1 ?></td><td><b><?= e($m['name']) ?></b><br><small><?= e($m['role']) ?></small></td>
<td><?= (int)$m['delivered'] ?></td><td><?= (int)$m['open_orders'] ?></td>
<td><?= $m['avg_stars'] ? '★ '.e($m['avg_stars']).' ('.(int)$m['reviews'].')' : 'sem avaliação ainda' ?></td></tr>
<?php endforeach; ?></table></div>

<h3 style="margin-top:34px">📈 Previsão de movimento (7 dias)</h3>
<div class="forecast">
<?php $max = $forecast ? max(1, ...array_map(fn($d)=>max($d['expected'],$d['booked']), $forecast)) : 1; ?>
<?php foreach ($forecast as $d): ?>
<div class="fc-day"><span><?= e($d['label']) ?></span>
<div class="fc-bar"><i style="width:<?= (int)round($d['expected']/$max*100) ?>%"></i></div>
<small><?= $d['closed'] ? 'fechado' : 'esperado '.e($d['expected']).' · agendado '.(int)$d['booked'] ?></small></div>
<?php endforeach; ?></div>

<h3 style="margin-top:34px">🔥 Mapa de calor da agenda</h3>
<div class="table-wrap"><table><tr><th>Dia</th><th>08–10</th><th>10–12</th><th>13–15</th><th>15–18</th></tr>
<?php foreach ($heatmap as $row): ?><tr><td><?= e($row['label']) ?></td>
<?php foreach ($row['cells'] as $c): ?><td class="heat-<?= e($c['level']) ?>"><?= (int)$c['count'] ?> · <?= e($c['level']) ?></td><?php endforeach; ?>
</tr><?php endforeach; ?></table></div>

<h3 style="margin-top:34px">🛗 Fila de elevadores</h3>
<div class="table-wrap"><table><tr><th>Posição</th><th>Ordem</th><th>Veículo</th><th>Etapa</th><th>Mecânico</th><th>Espera estimada</th></tr>
<?php foreach ($queue as $q): ?>
<tr><td><?= (int)$q['position'] ?></td><td><?= e($q['code']) ?></td><td><?= e($q['brand'].' '.$q['model']) ?></td>
<td><?= e(stage_label($q['stage'])) ?></td><td><?= e($q['mechanic'] ?? '—') ?></td>
<td><?= $q['eta_min']===0 ? 'na bancada' : '~'.(int)$q['eta_min'].' min' ?></td></tr>
<?php endforeach; ?></table></div>

<h3 style="margin-top:34px">📦 Estoque preditivo</h3>
<div class="table-wrap"><table><tr><th>Peça</th><th>Estoque</th><th>Uso/mês</th><th>Cobertura</th><th>Sugestão de compra</th><th>Risco</th></tr>
<?php foreach ($stock as $p): ?>
<tr><td><b><?= e($p['name']) ?></b><br><small><?= e($p['sku']) ?> · <?= e($p['zone']) ?></small></td>
<td><?= (int)$p['stock'] ?></td><td><?= e($p['monthly_use']) ?></td><td><?= (int)$p['cover_days'] ?> dias</td>
<td><?= (int)$p['suggest_buy'] > 0 ? 'comprar '.(int)$p['suggest_buy'] : '—' ?></td>
<td><span class="badge <?= $p['risk']==='critico'?'fire':($p['risk']==='atencao'?'':'ok') ?>"><?= e($p['risk']) ?></span></td></tr>
<?php endforeach; ?></table></div>
</div></section>
