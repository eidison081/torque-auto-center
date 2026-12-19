<section><div class="wrap">
<p class="eyebrow">Prova, não promessa</p>
<h2 class="big-title">ANTES × DEPOIS</h2>
<p class="lead">Arraste o controle e compare. Imagens ilustrativas geradas por IA, como sinalizado — na ordem real, a foto é do seu veículo, publicada pelo mecânico.</p>
<div class="compare-grid">
<?php foreach ([['Moto: da bancada pra rua','/assets/img/posters/moto-conserto.webp','/assets/img/posters/moto-depois.webp'],
['Carro: desmontado × pronto','/assets/img/posters/carro-desmontado.webp','/assets/img/posters/carro-conserto.webp'],
['Pintura: cabine × entrega','/assets/img/posters/pintura.webp','/assets/img/carro.webp']] as [$label,$before,$after]): ?>
<figure class="compare">
<div class="compare-box">
<img class="cmp-after" src="<?= e($after) ?>" alt="Depois — <?= e($label) ?>" loading="lazy">
<div class="cmp-before"><img src="<?= e($before) ?>" alt="Antes — <?= e($label) ?>" loading="lazy"></div>
<span class="cmp-tag left">ANTES</span><span class="cmp-tag right">DEPOIS</span>
<input type="range" min="0" max="100" value="50" aria-label="Comparar antes e depois: <?= e($label) ?>">
</div>
<figcaption><?= e($label) ?></figcaption>
</figure>
<?php endforeach; ?>
</div>
<p><a class="btn" href="/garagem">Ver a garagem viva</a> <a class="btn ghost" href="/simulador">Simular minha revisão</a></p>
</div></section>
