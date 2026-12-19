<?php /** Takes da oficina: vídeo curto com poster, lazy (data-src), sem autoplay
  com reduced-motion/economia de dados. $takeSet = lista de chaves; $takeTitle/$takeKicker opcionais. */
$allTakes = [
 'oficina'          => ['A oficina por inteiro', 'Elevadores, bancada e equipe trabalhando'],
 'moto-conserto'    => ['Moto na bancada', 'Relação, freio e ajuste fino'],
 'moto-depois'      => ['Moto pronta', 'Entrega com a chave na mão do dono'],
 'carro-desmontado' => ['Carro desmontado', 'Motor fora, peças na bancada, diagnóstico aberto'],
 'carro-conserto'   => ['Diagnóstico e teste', 'Scanner, motor ligado e prova final'],
 'pintura'          => ['Cabine de pintura', 'Funilaria e pintura com acabamento'],
];
$keys = $takeSet ?? array_keys($allTakes);
?>
<section class="takes" aria-label="Takes da oficina Torque">
<div class="wrap">
<p class="story-kicker"><span class="live-dot" aria-hidden="true"></span> <?= e($takeKicker ?? 'Takes da oficina · imagens ilustrativas geradas por IA') ?></p>
<h2 class="hs-title"><?= $takeTitle ?? 'Não é foto.<br><em>É a oficina.</em>' ?></h2>
</div>
<div class="takes-track" role="list">
<?php foreach ($keys as $k): if (!isset($allTakes[$k])) continue; [$t, $d] = $allTakes[$k]; ?>
<figure class="take" role="listitem">
<video class="take-video" data-src="/assets/video/<?= e($k) ?>.mp4" poster="/assets/img/posters/<?= e($k) ?>.webp"
  width="960" height="540" muted loop playsinline preload="none" aria-label="<?= e($t) ?> — <?= e($d) ?>"></video>
<button type="button" class="take-play" aria-label="Reproduzir ou pausar: <?= e($t) ?>"><span aria-hidden="true">▶</span></button>
<figcaption><strong><?= e($t) ?></strong><span><?= e($d) ?></span></figcaption>
</figure>
<?php endforeach; ?>
</div>
<p class="wrap takes-note">Toque em um take para pausar ou reproduzir. Vídeos curtos ilustrativos da rotina da oficina demonstrativa.</p>
</section>
