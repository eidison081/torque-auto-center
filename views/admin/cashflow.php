<?php $tabs=['/painel'=>'Dashboard','/painel/ordens'=>'Ordens','/painel/agenda'=>'Agenda','/painel/veiculos'=>'Veículos','/painel/mecanicos'=>'Mecânicos','/painel/estoque'=>'Estoque','/painel/caixa'=>'Caixa','/painel/mensagens'=>'Mensagens','/painel/mercado'=>'Mercado','/painel/inteligencia'=>'Inteligência']; $cur=parse_url($_SERVER['REQUEST_URI']??'/painel',PHP_URL_PATH); ?>
<section><div class="wrap">
<p class="eyebrow">Painel da oficina · sem senha para avaliação</p>
<h2 style="font-size:clamp(34px,5vw,54px)"><?= e($title) ?></h2>
<nav class="admin-nav" aria-label="Painel da oficina"><?php foreach($tabs as $u=>$l): ?><a class="<?= $cur===$u?'on':'' ?>" href="<?= $u ?>"<?= $cur===$u?' aria-current="page"':'' ?>><?= $l ?></a><?php endforeach; ?></nav>

<div class="kpis">
<div class="kpi"><span>Contratado</span><b><?= money($fin['contracted']) ?></b></div>
<div class="kpi"><span>Recebido</span><b><?= money($fin['received']) ?></b></div>
<div class="kpi"><span>Despesas pagas</span><b><?= money($fin['expenses']) ?></b></div>
<div class="kpi"><span>Caixa (recebido − despesas)</span><b><?= money($fin['net']) ?></b></div></div>
<p style="color:var(--mut)">Pendente a receber: <strong><?= money($fin['pending']) ?></strong>. Valor contratado não é dinheiro em caixa.</p>
<div class="split" style="align-items:start">
<div class="panel"><h3>Entradas</h3><div class="table-wrap"><table><tr><th>Data</th><th>Ordem</th><th>Método</th><th>Valor</th></tr>
<?php foreach($payments as $p): ?><tr><td><?= date('d/m/Y',strtotime($p['paid_at'])) ?></td><td><?= e($p['code']) ?></td><td><?= e($p['method']) ?></td><td><?= money((int)$p['amount_cents']) ?></td></tr><?php endforeach; ?></table></div></div>
<div><div class="panel"><h3>Saídas</h3><div class="table-wrap"><table><tr><th>Data</th><th>Descrição</th><th>Valor</th></tr>
<?php foreach($expenses as $x): ?><tr><td><?= date('d/m/Y',strtotime($x['paid_at'])) ?></td><td><?= e($x['description']) ?><br><small><?= e($x['category']) ?></small></td><td><?= money((int)$x['amount_cents']) ?></td></tr><?php endforeach; ?></table></div></div>
<form method="post" action="/painel/caixa/despesa" class="panel" style="margin-top:16px"><?= csrf_field() ?><h3>Nova despesa</h3>
<label>Descrição</label><input name="description" required>
<div class="row"><div><label>Categoria</label><input name="category" value="Geral"></div>
<div><label>Valor R$</label><input name="amount" inputmode="decimal" required></div></div>
<p><button class="btn">Registrar despesa</button></p></form></div></div>
</div></section>
