<?php $tabs=['/painel'=>'Dashboard','/painel/ordens'=>'Ordens','/painel/agenda'=>'Agenda','/painel/veiculos'=>'Veículos','/painel/mecanicos'=>'Mecânicos','/painel/estoque'=>'Estoque','/painel/caixa'=>'Caixa','/painel/mensagens'=>'Mensagens','/painel/mercado'=>'Mercado','/painel/inteligencia'=>'Inteligência']; $cur=parse_url($_SERVER['REQUEST_URI']??'/painel',PHP_URL_PATH); ?>
<section><div class="wrap">
<p class="eyebrow">Painel da oficina · sem senha para avaliação</p>
<h2 style="font-size:clamp(34px,5vw,54px)"><?= e($title) ?></h2>
<nav class="admin-nav" aria-label="Painel da oficina"><?php foreach($tabs as $u=>$l): ?><a class="<?= $cur===$u?'on':'' ?>" href="<?= $u ?>"<?= $cur===$u?' aria-current="page"':'' ?>><?= $l ?></a><?php endforeach; ?></nav>

<div class="kpis">
<div class="kpi"><span>Ordens abertas</span><b><?= $k['open'] ?></b></div>
<div class="kpi"><span>Prontas p/ retirar</span><b><?= $k['ready'] ?></b></div>
<div class="kpi"><span>Agendamentos hoje</span><b><?= $k['today'] ?></b></div>
<div class="kpi"><span>Peças em alerta</span><b><?= $k['low'] ?></b></div></div>
<div class="split" style="margin-top:18px;align-items:start">
<div class="panel"><h3>Recebido por mês</h3>
<?php $max=max(1,max(array_column($months,'value'))); ?>
<div class="bars"><?php foreach($months as $m): ?><div class="bar" style="height:<?= max(3,round($m['value']/$max*100)) ?>%" title="<?= e($m['label']) ?>: <?= money($m['value']) ?>"><span><?= e($m['label']) ?></span></div><?php endforeach; ?></div>
<p style="color:var(--mut);margin-top:34px">Contratado <?= money($fin['contracted']) ?> · Recebido <?= money($fin['received']) ?> · Pendente <?= money($fin['pending']) ?> · Despesas <?= money($fin['expenses']) ?> · <strong>Caixa <?= money($fin['net']) ?></strong></p></div>
<div class="panel"><h3>Ordens por etapa</h3><div class="table-wrap"><table>
<?php foreach($byStage as $r): ?><tr><td><?= e(stage_label($r['stage'])) ?></td><td><strong><?= (int)$r['c'] ?></strong></td></tr><?php endforeach; ?></table></div></div></div>
<div class="panel" style="margin-top:18px"><h3>Próximos agendamentos</h3><div class="table-wrap"><table>
<tr><th>Quando</th><th>Cliente</th><th>Serviço</th><th>Mecânico</th></tr>
<?php foreach($next as $a): ?><tr><td><?= date('d/m',strtotime($a['date'])) ?> <?= e($a['start_time']) ?>–<?= e($a['end_time']) ?></td><td><?= e($a['customer']) ?></td><td><?= e($a['service']) ?></td><td><?= e($a['mechanic']) ?></td></tr><?php endforeach; ?>
<?php if(!$next): ?><tr><td colspan="4">Nenhum agendamento futuro.</td></tr><?php endif; ?></table></div></div>
</div></section>
