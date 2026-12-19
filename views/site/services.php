<section><div class="wrap">
<p class="eyebrow"><?= $zone==='carro' ? 'Car Zone' : 'Moto Zone' ?></p>
<div class="sec-head"><h2>Serviços de <?= $zone==='carro' ? 'carro' : 'moto' ?></h2>
<p>Sem preço público: orçamento fechado depois do diagnóstico, dentro da sua ordem de serviço.</p></div>
<div class="actions" style="margin:0 0 24px">
<a class="btn <?= $zone==='carro'?'':'ghost' ?> small" href="/servicos?zona=carro">Car Zone</a>
<a class="btn <?= $zone==='moto'?'':'ghost' ?> small" href="/servicos?zona=moto">Moto Zone</a></div>
<div class="grid">
<?php foreach ($services as $s): ?>
<article class="card"><span class="pill fire"><?= $zone==='carro'?'Carro':'Moto' ?></span>
<h3><?= e($s['name']) ?></h3><p><?= e($s['description']) ?></p>
<div class="meta"><span class="pill">≈ <?= (int)$s['duration_minutes'] ?> min</span><span class="pill">Orçamento no diagnóstico</span></div>
<a class="btn small" href="/agendar?zona=<?= e($zone) ?>&servico=<?= (int)$s['id'] ?>">Agendar este</a></article>
<?php endforeach; ?>
</div></div></section>
