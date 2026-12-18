<?php $tabs=['/painel'=>'Dashboard','/painel/ordens'=>'Ordens','/painel/agenda'=>'Agenda','/painel/veiculos'=>'Veículos','/painel/mecanicos'=>'Mecânicos','/painel/estoque'=>'Estoque','/painel/caixa'=>'Caixa','/painel/mensagens'=>'Mensagens','/painel/inteligencia'=>'Inteligência']; $cur=parse_url($_SERVER['REQUEST_URI']??'/painel',PHP_URL_PATH); ?>
<section><div class="wrap">
<p class="eyebrow">Painel da oficina · sem senha para avaliação</p>
<h2 style="font-size:clamp(34px,5vw,54px)"><?= e($title) ?></h2>
<nav class="admin-nav"><?php foreach($tabs as $u=>$l): ?><a class="<?= $cur===$u?'on':'' ?>" href="<?= $u ?>"><?= $l ?></a><?php endforeach; ?></nav>

<div class="table-wrap panel"><table><tr><th>Ordem</th><th>Cliente / veículo</th><th>Etapa</th><th>Orçamento</th><th>Pago / saldo</th><th>Ações</th></tr>
<?php foreach($rows as $o): $bal=max(0,(int)$o['budget_cents']-(int)$o['paid']); ?>
<tr><td><strong><?= e($o['code']) ?></strong><br><small><?= e($o['service']??'') ?><br><?= e($o['mechanic']??'') ?></small></td>
<td><?= e($o['customer']) ?><br><small><?= e(phone_mask($o['phone'])) ?> · <?= e($o['brand'].' '.$o['model']) ?> <?= e($o['plate']??'') ?></small></td>
<td><span class="badge <?= $o['stage']==='pronto'?'ok':($o['stage']==='cancelado'?'bad':'fire') ?>"><?= e(stage_label($o['stage'])) ?></span>
<?php if($o['budget_approved']): ?><br><span class="badge ok">Orçamento aprovado</span><?php endif; ?></td>
<td><?= money((int)$o['budget_cents']) ?>
<form method="post" action="/painel/ordens/orcamento"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
<input name="budget" inputmode="decimal" placeholder="Novo R$" style="width:110px;padding:7px"> <button class="btn small ghost">Salvar</button></form></td>
<td><?= money((int)$o['paid']) ?> / <strong><?= money($bal) ?></strong>
<?php if($bal>0): ?><form method="post" action="/painel/ordens/pagamento"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
<input name="amount" inputmode="decimal" placeholder="R$" style="width:90px;padding:7px">
<select name="method" style="width:auto;padding:7px"><option>Pix</option><option>Cartão</option><option>Dinheiro</option></select>
<button class="btn small">Receber</button></form><?php endif; ?></td>
<td><form method="post" action="/painel/ordens/etapa"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
<select name="stage" style="width:auto;padding:8px"><?php foreach(['recebido','diagnostico','aguardando_peca','em_servico','pronto','entregue','cancelado'] as $s): ?>
<option value="<?= $s ?>" <?= $o['stage']===$s?'selected':'' ?>><?= e(stage_label($s)) ?></option><?php endforeach; ?></select>
<button class="btn small ghost">Mudar etapa</button></form>
<details class="event-form"><summary>Publicar atualização c/ foto</summary>
<form method="post" action="/painel/ordens/atualizacao" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
<input name="title" required placeholder="Ex.: Relação nova montada" style="padding:8px;margin:6px 0">
<textarea name="note" rows="2" placeholder="O que foi feito / medido…" style="padding:8px"></textarea>
<label style="margin:6px 0">Foto da bancada<input type="file" name="photo" accept="image/jpeg,image/png,image/webp" style="padding:6px"></label>
<select name="photo_preset" style="padding:8px"><option value="">Sem foto / usar a enviada</option>
<option value="/assets/img/moto.webp">Foto demo: moto</option><option value="/assets/img/carro.webp">Foto demo: carro</option>
<option value="/assets/img/equipe.webp">Foto demo: equipe</option></select>
<button class="btn small">Publicar pro cliente</button></form></details></td></tr>
<?php endforeach; ?></table></div>
</div></section>
