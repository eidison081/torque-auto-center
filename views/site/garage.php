<section class="garage-hero"><div class="wrap">
<p class="eyebrow"><span class="live-dot" aria-hidden="true"></span> Garagem viva · atualiza sozinha</p>
<h2 class="sim-title">A oficina,<br><em>agora.</em></h2>
<p class="sim-lead">Cada elevador é uma ordem real do sistema: etapa, mecânico responsável e progresso. Placa mascarada por privacidade — o dono vê tudo, com foto, na área dele.</p>
<p class="garage-clock">Quadro gerado às <b id="garage-clock"><?= e($board['generated_at']) ?></b> · <b id="garage-total"><?= (int)$board['total'] ?></b> veículos na oficina</p>
</div></section>
<?php $takeSet=['oficina','moto-conserto','carro-desmontado','carro-conserto']; $takeKicker='Da bancada · takes ilustrativos'; $takeTitle='Graxa, fogo<br><em>e teste final.</em>'; include __DIR__ . '/takes.php'; ?>
<section style="padding-top:6px"><div class="wrap">
<div class="stage-strip" id="stage-strip" aria-label="Veículos por etapa">
<?php foreach (\Torque\Services\GarageService::STAGES as $s): ?>
<div class="stage-cell"><b data-stage="<?= e($s) ?>"><?= (int)($board['counts'][$s]??0) ?></b><span><?= e(stage_label($s)) ?></span></div>
<?php endforeach; ?></div>
<div class="bays" id="bays">
<?php foreach ($board['bays'] as $b): ?>
<article class="bay">
<img src="<?= e($b['photo']) ?>" alt="" loading="lazy" decoding="async">
<div class="bay-shade"></div>
<div class="bay-in">
<p class="bay-top"><span><?= e($b['bay']) ?></span><span class="badge fire"><?= e($b['stage_label']) ?></span></p>
<h3><?= e($b['vehicle']) ?></h3>
<p class="bay-meta">Placa <?= e($b['plate']) ?> · <?= e($b['service']) ?><br>Mecânico: <b><?= e($b['mechanic']) ?></b> · <?= (int)$b['events'] ?> atualizações com foto</p>
<div class="progress" role="progressbar" aria-valuenow="<?= (int)$b['progress'] ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Progresso <?= (int)$b['progress'] ?>%"><i style="width:<?= (int)$b['progress'] ?>%"></i></div>
<p class="bay-pct"><?= (int)$b['progress'] ?>% do caminho até a entrega</p>
</div></article>
<?php endforeach; ?>
<?php if (!$board['bays']): ?><div class="panel"><h3>Elevadores livres</h3><p style="color:var(--mut)">Nenhum veículo agora. <a href="/simulador">Simule sua revisão</a> e entre para a garagem.</p></div><?php endif; ?>
</div>
<div class="cta" style="margin-top:34px"><div><h3 style="font-size:34px">Teu veículo aqui dentro?</h3>
<p style="color:var(--mut)">Entra com código + telefone e vê etapa, fotos do mecânico e orçamento para aprovar no celular.</p></div>
<a class="btn" href="/acompanhar">Acompanhar o meu →</a></div>
</div></section>
