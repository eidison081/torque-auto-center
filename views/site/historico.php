<section><div class="wrap" style="max-width:980px">
<p class="eyebrow">Histórico do veículo · via QR</p>
<h2 style="font-size:clamp(36px,6vw,60px)"><?= e($order['brand'].' '.$order['model']) ?></h2>
<p style="color:var(--mut)">Ordem <?= e($order['code']) ?> · etapa <?= e(stage_label($order['stage'])) ?> · placa mascarada <?= e(\Torque\Services\GarageService::plateMask($order['plate'] ?? '')) ?> · dados fictícios de demonstração</p>
<div class="split" style="margin-top:24px">
<div class="panel"><h3>Linha do tempo</h3>
<?php foreach ($events as $ev): ?>
<article class="event"><?php if (!empty($ev['photo'])): ?><img src="<?= e($ev['photo']) ?>" alt="" loading="lazy"><?php endif; ?>
<div><strong><?= e($ev['title']) ?></strong><p><?= e($ev['note'] ?? '') ?></p><small><?= date('d/m/Y H:i',strtotime($ev['created_at'])) ?></small></div></article>
<?php endforeach; ?></div>
<div class="panel"><h3>Garantia digital</h3>
<?php if ($warranty): ?><p><b><?= e($warranty['code']) ?></b> · <?= (int)$warranty['months'] ?> meses<br><?= e($warranty['coverage']) ?><br>Válida até <?= date('d/m/Y',strtotime($warranty['valid_until'])) ?></p>
<?php else: ?><p>Sem garantia registrada.</p><?php endif; ?>
<h3>Checklist de 50 itens</h3>
<p><b><?= $checkDone ?>/50</b> conferidos com foto.</p>
<div class="fc-bar"><i style="width:<?= (int)round($checkDone/50*100) ?>%"></i></div>
</div></div>
</div></section>
