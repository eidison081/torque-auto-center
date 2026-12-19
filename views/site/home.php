<?php /** Home CINEMA — redesign nível superior 18/12: parallax em camadas, faíscas,
  tipografia experimental, RPM interativo, scroll horizontal. Fugir do padrão
  texto-de-um-lado/foto-do-outro da Clínica e da Dominus. */ ?>
<div class="preloader" id="preloader" aria-hidden="true">
  <div class="pre-in">
    <p class="pre-word"><span>T</span><span>O</span><span>R</span><span>Q</span><span>U</span><span>E</span></p>
    <div class="pre-bar"><i></i></div>
    <p class="pre-sub">GIRANDO A CHAVE…</p>
  </div>
</div>
<div class="cursor-ring" id="cursor-ring" aria-hidden="true"></div>

<section class="mega-hero" id="hero">
<img class="bg layer" draggable="false" data-depth="14" src="/assets/img/hero.webp" srcset="/assets/img/hero-mobile.webp 800w, /assets/img/hero.webp 1600w" sizes="100vw" alt="Oficina Torque: moto no elevador e carro com capô aberto, mecânicos trabalhando" fetchpriority="high">
<div class="mega-shade layer" data-depth="6" aria-hidden="true"></div>
<canvas class="sparks" id="sparks" aria-hidden="true"></canvas>
<div class="grain" aria-hidden="true"></div>
<p class="mega-rail" aria-hidden="true">CARRO ✦ MOTO ✦ DIAGNÓSTICO ✦ FREIOS ✦ INJEÇÃO ✦ SUSPENSÃO ✦</p>
<div class="mega-in layer" data-depth="-8">
<p class="eyebrow">Torque Auto Center · Cabo de Santo Agostinho/PE</p>
<h1 class="mega-title" aria-label="Ferro. Fogo. Motor.">
<span class="line"><i>Ferro.</i></span>
<span class="line fire"><i>Fogo.</i></span>
<span class="line outline"><i>Motor.</i></span>
</h1>
<p class="mega-sub">Não é vitrine: simula a revisão pelo km, vê a garagem trabalhando ao vivo e aprova o orçamento com foto, no celular.</p>
</div>

<div class="rpm" id="rpm">
  <svg viewBox="0 0 200 128" role="img" aria-label="Conta-giros interativo">
    <path class="rpm-arc" d="M22 112 A86 86 0 0 1 178 112"/>
    <path class="rpm-red" d="M152 44 A86 86 0 0 1 178 112"/>
    <?php for ($i = 0; $i <= 8; $i++): $a = deg2rad(180 - $i * 22.5); ?>
    <line class="rpm-tick<?= $i >= 7 ? ' red' : '' ?>" x1="<?= round(100 + 74 * cos($a), 1) ?>" y1="<?= round(112 - 74 * sin($a), 1) ?>" x2="<?= round(100 + 86 * cos($a), 1) ?>" y2="<?= round(112 - 86 * sin($a), 1) ?>"/>
    <text class="rpm-num" x="<?= round(100 + 60 * cos($a), 1) ?>" y="<?= round(112 - 60 * sin($a) + 4, 1) ?>"><?= $i ?></text>
    <?php endfor; ?>
    <g class="rpm-needle" id="rpm-needle"><line x1="100" y1="112" x2="34" y2="112"/></g>
    <circle class="rpm-hub" cx="100" cy="112" r="8"/>
  </svg>
  <p class="rpm-read"><b id="rpm-val">900</b><small>RPM ×1</small></p>
  <div class="rpm-bars" aria-hidden="true"><?php for ($i = 0; $i < 14; $i++): ?><i></i><?php endfor; ?></div>
  <button type="button" class="rpm-btn magnetic" id="rpm-btn" aria-describedby="rpm-hint">Segura e acelera</button>
  <p class="rpm-hint" id="rpm-hint">Pressiona e segura — sobe o som do motor junto.</p>
</div>

<p class="mega-word layer" data-depth="20" aria-hidden="true">TORQUE</p>
<nav class="mega-actions" aria-label="Ações principais">
<a class="mega-act primary magnetic" href="/simulador"><span>Simular minha revisão</span><b aria-hidden="true">→</b></a>
<a class="mega-act magnetic" href="/garagem"><span>Garagem viva · <?= (int)$board['total'] ?> agora</span><b aria-hidden="true">→</b></a>
</nav>
</section>

<div class="marquee" aria-hidden="true"><div class="marquee-track">
<span>CAR ZONE ✦ MOTO ZONE ✦ DIAGNÓSTICO ELETRÔNICO ✦ FREIOS ✦ SUSPENSÃO ✦ INJEÇÃO ✦ ELÉTRICA ✦ ALINHAMENTO ✦&nbsp;</span><span>CAR ZONE ✦ MOTO ZONE ✦ DIAGNÓSTICO ELETRÔNICO ✦ FREIOS ✦ SUSPENSÃO ✦ INJEÇÃO ✦ ELÉTRICA ✦ ALINHAMENTO ✦&nbsp;</span>
</div></div>

<section class="split-zones" id="zonas" aria-label="Escolha sua zona">
<a class="zone-big car" href="/servicos?zona=carro">
<img class="layer" data-depth="10" src="/assets/img/carro.webp" srcset="/assets/img/carro-mobile.webp 800w, /assets/img/carro.webp 1400w" sizes="(max-width:760px) 100vw, 60vw" alt="Mecânica fazendo diagnóstico eletrônico em carro" decoding="async">
<span class="zone-ghost" aria-hidden="true">CAR</span>
<span class="zone-body"><small>Elevador 01 · equipe de carro</small><strong>CAR<em>ZONE</em></strong>
<span class="zone-list">Revisão · Freios · Suspensão · Injeção · Ar-condicionado · Alinhamento</span>
<span class="zone-go">Ver serviços de carro <b aria-hidden="true">→</b></span></span>
</a>
<a class="zone-big moto" href="/servicos?zona=moto">
<img class="layer" data-depth="10" src="/assets/img/moto.webp" srcset="/assets/img/moto-mobile.webp 800w, /assets/img/moto.webp 1400w" sizes="(max-width:760px) 100vw, 60vw" alt="Mecânico ajustando relação e roda traseira de moto" decoding="async">
<span class="zone-ghost" aria-hidden="true">MOTO</span>
<span class="zone-body"><small>Elevador 02 · equipe de moto</small><strong>MOTO<em>ZONE</em></strong>
<span class="zone-list">Revisão · Injeção · Freios · Kit relação · Elétrica · Suspensão</span>
<span class="zone-go">Ver serviços de moto <b aria-hidden="true">→</b></span></span>
</a>
<p class="split-tag" aria-hidden="true">DUAS ZONAS · UMA OFICINA</p>
<span class="split-vs" aria-hidden="true">×</span>
</section>

<?php include __DIR__ . '/takes.php'; ?>

<section class="machine" id="sistema">
<div class="wrap">
<p class="story-kicker reveal"><span class="live-dot" aria-hidden="true"></span> Sistema, não vitrine</p>
<h2 class="hs-title reveal">A oficina<br><em>funcionando.</em></h2>
<div class="machine-grid">
<div class="machine-live reveal">
<div class="machine-head"><strong>Garagem viva</strong><span><b id="garage-total"><?= (int)$board['total'] ?></b> veículos · <span id="garage-clock"><?= e($board['generated_at']) ?></span></span></div>
<div class="bays compact" id="bays">
<?php foreach (array_slice($board['bays'],0,4) as $b): ?>
<article class="bay"><img src="<?= e($b['photo']) ?>" alt="" loading="lazy" decoding="async"><div class="bay-shade"></div>
<div class="bay-in"><p class="bay-top"><span><?= e($b['bay']) ?></span><span class="badge fire"><?= e($b['stage_label']) ?></span></p>
<h3><?= e($b['vehicle']) ?></h3><p class="bay-meta">Placa <?= e($b['plate']) ?> · <?= e($b['mechanic']) ?></p>
<div class="progress"><i style="width:<?= (int)$b['progress'] ?>%"></i></div><p class="bay-pct"><?= (int)$b['progress'] ?>% até a entrega</p></div></article>
<?php endforeach; ?></div>
<a class="btn ghost" href="/garagem">Ver todos os elevadores →</a>
</div>
<form method="post" action="/simulador" class="panel sim-form reveal"><?= csrf_field() ?>
<p class="story-kicker">Simulador de revisão</p>
<h3 class="machine-sim-title">Quantos km<br>tem sua máquina?</h3>
<div class="zone-toggle" role="radiogroup" aria-label="Tipo de veículo">
<label><input type="radio" name="zone" value="carro" checked><span>🚗 Carro</span></label>
<label><input type="radio" name="zone" value="moto"><span>🏍️ Moto</span></label></div>
<label for="home-km">Quilometragem: <b id="home-km-out">30.000 km</b></label>
<input id="home-km" name="km" type="range" min="1000" max="200000" step="500" value="30000">
<label for="home-usage">Uso</label><select id="home-usage" name="usage">
<option value="urbano">Cidade / dia a dia</option><option value="estrada">Estrada / viagem</option>
<option value="pesado">Pesado: entrega, app, trilha</option></select>
<p><button class="btn sim-go" type="submit">Montar meu plano →</button></p>
<p class="sim-note">Plano item a item, peça no estoque, tempo, faixa e horário real. 20 segundos.</p>
</form>
</div></div></section>

<section class="mega-stats" id="numeros" aria-label="A Torque em números">
<div class="stat reveal"><b data-count="<?= (int)$board['total'] ?>">0</b><span>veículos na<br>garagem agora</span></div>
<div class="stat reveal"><b data-count="2">0</b><span>zonas com<br>equipe própria</span></div>
<div class="stat reveal"><b data-count="4">0</b><span>mecânicos<br>com nome na ordem</span></div>
<div class="stat reveal"><b data-count="20">0</b><span>segundos para<br>simular a revisão</span></div>
</section>

<section class="story" id="como-funciona">
<p class="story-kicker reveal">Do agendamento à entrega</p>
<h2 class="story-title reveal">O sistema<br><em>faz.</em></h2>
<div class="story-step reveal"><span class="story-num" aria-hidden="true">01</span><div><h3>Simule</h3><p>Km, uso e sintomas viram plano: o que fazer agora, o que esperar, peça no estoque e faixa estimada.</p></div></div>
<div class="story-step alt reveal"><span class="story-num" aria-hidden="true">02</span><div><h3>Agenda sozinho</h3><p>O plano já traz horário livre do mecânico compatível. Um toque e a vaga é sua, sem representante.</p></div></div>
<div class="story-step reveal"><span class="story-num" aria-hidden="true">03</span><div><h3>Acompanha ao vivo</h3><p>Elevador, etapa e foto da bancada no seu celular. Orçamento aprova ali mesmo, saldo sempre visível.</p></div></div>
<div class="story-step alt reveal"><span class="story-num" aria-hidden="true">04</span><div><h3>Entrega provada</h3><p>Teste final registrado, peças velhas na caixa e histórico completo guardado na ordem.</p></div></div>
</section>

<section class="crew" id="equipe">
<img class="bg layer" data-depth="12" src="/assets/img/equipe.webp" srcset="/assets/img/equipe-mobile.webp 800w, /assets/img/equipe.webp 1600w" sizes="100vw" alt="Equipe da Torque trabalhando: freio, torquímetro e motor de moto" loading="lazy" decoding="async">
<div class="crew-shade" aria-hidden="true"></div>
<div class="grain" aria-hidden="true"></div>
<div class="crew-in">
<p class="eyebrow reveal">Equipe · pôster da oficina</p>
<h2 class="crew-title reveal">Graxa na mão,<br>responsa no serviço.</h2>
<div class="crew-rows">
<?php $i = 0; foreach ($mechanics as $m): $i++; ?>
<div class="crew-row reveal"><span class="crew-idx" aria-hidden="true"><?= str_pad((string)$i, 2, '0', STR_PAD_LEFT) ?></span><strong><?= e($m['name']) ?></strong><span><?= e($m['role']) ?></span></div>
<?php endforeach; ?>
</div>
<p class="crew-note reveal">Cada ordem tem um responsável com nome — você sabe exatamente quem está mexendo na sua máquina.</p>
</div>
</section>

<section><div class="wrap">
<p class="eyebrow reveal">Sistema completo · sem modo TV</p>
<h2 class="big-title reveal">TUDO QUE A<br>OFICINA FAZ.</h2>
<div class="check-grid">
<?php foreach ([['/diagnostico','Diagnóstico por sintomas','Causas ranqueadas, urgência e serviço certo.'],
['/diagnostico','Quiz: que barulho é esse?','Ouve o som sintetizado e acerta o defeito.'],
['/antes-depois','Antes × depois','Comparador arrastável da prova do serviço.'],
['/clube','Clube + indicação','Pontos, crédito, amigo com 15% e preço dinâmico transparente.'],
['/frota','Frota de empresas','Alerta de revisão por km e por data.'],
['/teia','Teia de fluxo','Blocos editáveis que o assistente obedece.'],
['/acompanhar','QR, garantia e PDF','Histórico escaneável, checklist de 50 itens e assinatura digital.'],
['/painel/inteligencia','Inteligência do painel','Ranking, previsão, mapa de calor, fila e estoque preditivo.'],
['/compramos-seu-veiculo','Compramos seu veículo','Estima ano, km e estado; oferta registrada no painel.'],
['/pecas','Peças injeção e carburado','Catálogo com estoque real e reserva com baixa.'],
['/pecas#troca','Deixe a velha, pague menos','Troca da base: até −25% na peça nova.'],
['/onde-estamos','Onde estamos','Mapa, endereço demonstrativo, redes sociais e CNPJ fictício.']] as [$href,$title,$desc]): ?>
<a class="panel reveal" href="<?= $href ?>" style="text-decoration:none;color:inherit"><h3><?= e($title) ?></h3><p style="color:var(--mut)"><?= e($desc) ?></p></a>
<?php endforeach; ?>
</div></div></section>

<section class="mega-cta">
<a href="/simulador"><span class="reveal">Barulho estranho?</span><strong class="reveal">Simule antes<br>de quebrar →</strong><small class="reveal">Plano, peça, tempo e horário em 20 segundos.</small></a>
</section>
