<section><div class="wrap" style="max-width:980px">
<p class="eyebrow">Área do cliente · sem senha</p>
<h2 style="font-size:clamp(36px,6vw,60px)">Acompanhar meu veículo</h2>
<?php if (!$order): ?>
<div class="split" style="margin-top:26px">
<form method="post" action="/acompanhar/entrar" class="panel"><?= csrf_field() ?>
<label for="code">Código da ordem ou do agendamento</label><input id="code" name="code" required placeholder="Ex.: TORQUE-DEMO2026">
<label for="phone">Telefone cadastrado</label><input id="phone" name="phone" required inputmode="tel" placeholder="(81) 99999-9999">
<p><button class="btn">Ver minha ordem</button></p></form>
<?php if (!empty($appointment)): ?><div class="panel"><h3>Teu agendamento</h3>
<p><b><?= e($appointment['code']) ?></b> · <?= e($appointment['service']) ?> com <?= e($appointment['mechanic']) ?><br>
<?= date('d/m/Y',strtotime($appointment['date'])) ?> às <?= e($appointment['start_time']) ?>–<?= e($appointment['end_time']) ?> · status <?= e($appointment['status']) ?></p>
<?php if (!empty($appointment['order_code'])): ?><p>Veículo recebido: ordem <b><?= e($appointment['order_code']) ?></b>. Entra com esse código + telefone para acompanhar.</p>
<?php else: ?><p style="color:var(--mut)">Ainda não recebido na oficina — por isso não aparece na garagem viva. Ao receber, vira ordem de serviço.</p><?php endif; ?>
<form method="post" action="/acompanhar/sair"><?= csrf_field() ?><button class="btn ghost small">Sair</button></form></div><?php endif; ?>
<div class="panel"><h3>Professor, entra em um clique</h3>
<p style="color:var(--mut)">Demonstração fictícia completa: etapa, orçamento, sinal pago e saldo.</p>
<form method="post" action="/acompanhar/demo"><?= csrf_field() ?><button class="btn">Abrir demonstração</button></form></div>
</div>
<?php else: $paid = \Torque\Services\FinanceService::paidForOrder((int)$order['id']); $balance = max(0,(int)$order['budget_cents']-$paid);
$stages=['recebido','diagnostico','aguardando_peca','em_servico','pronto','entregue']; $idx=array_search($order['stage'],$stages,true); ?>
<div class="panel" style="margin-top:26px">
<div style="display:flex;justify-content:space-between;gap:16px;flex-wrap:wrap">
<div><span class="badge fire"><?= e($order['code']) ?></span> <span class="demo-tag">Dados fictícios</span>
<h3 style="font-size:34px;margin-top:10px"><?= e($order['brand'].' '.$order['model']) ?> <?= $order['year']?'· '.e($order['year']):'' ?></h3>
<p style="color:var(--mut)"><?= e($order['customer_name']) ?> · <?= e($order['service_name'] ?? 'Serviço') ?> · Mecânico: <?= e($order['mechanic_name'] ?? 'a definir') ?> · Placa <?= e($order['plate'] ?? '—') ?></p></div>
<form method="post" action="/acompanhar/sair"><?= csrf_field() ?><button class="btn ghost small">Sair</button></form></div>
<p class="live-line"><span class="live-dot" aria-hidden="true"></span> Ao vivo: <b id="live-stage"><?= e(stage_label($order['stage'])) ?></b> · <span id="live-events"><?= count($events) ?> atualizações</span> <small>(atualiza sozinho)</small></p>
<div class="timeline" id="client-timeline">
<?php foreach ($stages as $i=>$s): ?><div class="tl <?= $idx!==false && $i<$idx?'done':($i===$idx?'now':'') ?>"><?= e(stage_label($s)) ?></div><?php endforeach; ?>
</div>
<?php if (!empty($order['diagnosis'])): ?><p><strong>Diagnóstico:</strong> <?= e($order['diagnosis']) ?></p><?php endif; ?>
<h3 style="margin-top:24px">Da bancada para você <span class="demo-tag">foto do mecânico</span></h3>
<div class="events" id="events-feed">
<?php foreach ($events as $ev): ?>
<article class="event">
<?php if (!empty($ev['photo'])): ?><img src="<?= e($ev['photo']) ?>" alt="Foto da atualização: <?= e($ev['title']) ?>" loading="lazy" decoding="async"><?php endif; ?>
<div><strong><?= e($ev['title']) ?></strong>
<p><?= e($ev['note'] ?? '') ?></p>
<small><?= e($ev['author']) ?> · <?= date('d/m/Y H:i', strtotime($ev['created_at'])) ?></small></div>
</article>
<?php endforeach; ?>
<?php if (!$events): ?><p style="color:var(--mut)">Ainda sem atualização. Assim que o mecânico publicar, aparece aqui.</p><?php endif; ?>
</div>
<h3 style="margin-top:24px">Orçamento</h3>
<div class="table-wrap"><table><tr><th>Item</th><th>Qtd</th><th>Valor</th></tr>
<?php foreach ($items as $it): ?><tr><td><?= e($it['description']) ?></td><td><?= (int)$it['qty'] ?></td><td><?= money((int)$it['amount_cents']) ?></td></tr><?php endforeach; ?>
<?php if (!$items): ?><tr><td colspan="3">Orçamento ainda em diagnóstico.</td></tr><?php endif; ?></table></div>
<div class="kpis plan-kpis" style="margin-top:18px">
<div class="kpi"><span>Total do orçamento</span><b><?= money((int)$order['budget_cents']) ?></b></div>
<div class="kpi"><span>Sinal / já pago</span><b><?= money($paid) ?></b></div>
<div class="kpi"><span>Saldo na entrega</span><b><?= money($balance) ?></b></div></div>
<?php if ($payments): ?><h3 style="margin-top:24px">Pagamentos registrados</h3><div class="table-wrap"><table><tr><th>Data</th><th>Método</th><th>Valor</th><th>Obs.</th></tr>
<?php foreach ($payments as $p): ?><tr><td><?= date('d/m/Y',strtotime($p['paid_at'])) ?></td><td><?= e($p['method']) ?></td><td><?= money((int)$p['amount_cents']) ?></td><td><?= e($p['note'] ?? '') ?></td></tr><?php endforeach; ?></table></div><?php endif; ?>

<?php $checkDone = count(array_filter($checklist ?? [], fn($i)=>$i['status']==='ok')); ?>
<div class="split" style="margin-top:26px">
<div class="panel"><h3>Histórico com QR</h3>
<?php if (!empty($qrActive)): ?><img src="/acompanhar/qr.svg" alt="QR do histórico do veículo" width="150" height="150" style="background:#fff;padding:8px;border-radius:12px">
<?php else: ?><p style="color:var(--mut)">QR revogado — ninguém acessa o histórico por ele. Renova abaixo se quiser um novo.</p><?php endif; ?>
<p style="color:var(--mut)">Cola no para-brisa/tanque: quem escanear vê etapa, fotos e garantia — sem telefone nem placa completa.</p>
<p><a class="btn ghost small" href="/acompanhar/historico.pdf">Baixar histórico em PDF</a></p>
<form method="post" action="/acompanhar/qr/renovar" class="inline"><?= csrf_field() ?><button class="btn ghost small">Renovar QR</button></form>
<form method="post" action="/acompanhar/qr/revogar" class="inline"><?= csrf_field() ?><button class="btn ghost small">Revogar QR</button></form></div>
<div class="panel"><h3>Garantia digital</h3>
<?php if (!empty($warranty)): ?><p><b><?= e($warranty['code']) ?></b> · <?= (int)$warranty['months'] ?> meses<br><?= e($warranty['coverage']) ?><br>Início <?= date('d/m/Y',strtotime($warranty['starts_at'] ?? $warranty['valid_until'])) ?> · válida até <?= date('d/m/Y',strtotime($warranty['valid_until'])) ?></p>
<?php else: ?><p style="color:var(--mut)">Garantia é emitida na entrega do veículo — ainda não concedida.</p><?php endif; ?>
<h3>Clube Torque</h3>
<?php if (!empty($club)): ?><p><b><?= number_format($club['points'],0,',','.') ?> pontos</b> · <?= e($club['level']) ?> · crédito <?= money($club['credit_cents']) ?><br>
Código de indicação: <b><?= e($club['referral_code'] ?? '—') ?></b> (amigo −15%, você +200 pts)</p><?php endif; ?>
<?php if (!empty($queue)): ?><p>Fila de elevadores: posição <b><?= (int)$queue['position'] ?></b><?= $queue['eta_min'] ? ' · espera estimada ~'.(int)$queue['eta_min'].' min' : ' · na bancada' ?></p><?php endif; ?>
</div></div>

<h3 style="margin-top:28px">Checklist de 50 itens <span class="demo-tag"><?= $checkDone ?>/50 com foto</span></h3>
<div class="fc-bar"><i style="width:<?= (int)round($checkDone/50*100) ?>%"></i></div>
<?php $cats=[]; foreach (($checklist ?? []) as $i) $cats[$i['category']][]=$i; ?>
<div class="check-grid">
<?php foreach ($cats as $cat=>$items): ?><details class="panel"><summary><b><?= e($cat) ?></b> · <?= count(array_filter($items,fn($i)=>$i['status']==='ok')) ?>/<?= count($items) ?></summary>
<?php foreach ($items as $i): ?><p class="check-item"><?= $i['status']==='ok'?'✅':($i['status']==='atencao'?'⚠️':'⬜') ?> <?= e($i['item']) ?><?php if (!empty($i['photo'])): ?> · <a href="<?= e($i['photo']) ?>" target="_blank" rel="noopener">foto</a><?php endif; ?></p><?php endforeach; ?>
</details><?php endforeach; ?>
</div>

<div class="split" style="margin-top:26px">
<form method="post" action="/acompanhar/lembrete-km" class="panel"><?= csrf_field() ?>
<h3>Lembrete por km</h3>
<label>Km atual <input name="current_km" type="number" min="1" value="<?= (int)($order['km'] ?? 0) ?: '' ?>" required></label>
<label>Avisar a cada (km) <input name="every_km" type="number" min="1000" step="500" value="5000" required></label>
<p><button class="btn small">Ligar lembrete</button></p></form>
<form method="post" action="/acompanhar/avaliar" class="panel"><?= csrf_field() ?>
<h3>Avaliar o mecânico</h3>
<label>Estrelas <select name="stars"><option>5</option><option>4</option><option>3</option><option>2</option><option>1</option></select></label>
<label>Comentário <input name="comment" maxlength="500" placeholder="Como foi?"></label>
<p><button class="btn small">Enviar avaliação</button></p></form>
</div>

<div class="panel" style="margin-top:26px"><h3>Benefícios no orçamento</h3>
<p style="color:var(--mut)">Indicação, crédito do clube e desconto fora de pico aplicados de verdade sobre o orçamento, uma única vez, com registro auditável.</p>
<form method="post" action="/acompanhar/beneficios"><?= csrf_field() ?><button class="btn small">Aplicar meus benefícios</button></form></div>
<div class="panel" style="margin-top:26px"><h3>Aprovação do orçamento</h3>
<p style="color:var(--mut)">Dois jeitos, os dois registrados com data, hora e valor exato aprovado: <b>aprovação por clique</b> (botão abaixo) ou <b>aceite com assinatura desenhada</b> (quadro abaixo). Nenhum dos dois é certificação digital. Se o orçamento mudar depois do aceite, ele é invalidado e pedimos nova aprovação.</p>
<?php if (!empty($approval)): ?><p>✅ <?= $approval['method']==='clique' ? 'Aprovado por clique' : 'Aceito com assinatura desenhada' ?> por <b><?= e($approval['name']) ?></b> em <?= date('d/m/Y H:i',strtotime($approval['signed_at'])) ?> — valor <?= money((int)$approval['budget_cents']) ?></p><?php endif; ?>
<form method="post" action="/acompanhar/assinar" id="sign-form"><?= csrf_field() ?>
<label>Teu nome <input name="name" required placeholder="Nome completo"></label>
<canvas id="sign-pad" width="640" height="180" aria-label="Área de assinatura"></canvas>
<input type="hidden" name="signature" id="sign-data">
<p><button type="button" class="btn ghost small" id="sign-clear">Limpar</button>
<button class="btn small">Assinar e aprovar orçamento</button></p></form></div>

<div class="actions">
<?php if (!$order['budget_approved'] && (int)$order['budget_cents']>0): ?>
<form method="post" action="/acompanhar/aprovar"><?= csrf_field() ?><button class="btn">Aprovar orçamento por clique</button></form>
<?php elseif ($order['budget_approved']): ?><span class="badge ok">Orçamento aprovado</span><?php endif; ?>
<a class="btn ghost" href="/acompanhar/calendario.ics">Baixar lembrete (.ics)</a>
<a class="btn ghost" href="https://wa.me/5581999990000?text=Ol%C3%A1%2C%20sobre%20a%20ordem%20<?= e($order['code']) ?>" target="_blank" rel="noopener">WhatsApp demonstrativo</a>
</div></div>
<?php endif; ?>
</div></section>
