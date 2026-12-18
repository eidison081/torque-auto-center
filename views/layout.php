<?php /** @var string $title @var string $content */ ?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($title) ?> — Torque Auto Center</title>
<meta name="description" content="Garagem viva e simulador de revisão: plano por km, peça no estoque, tempo, faixa estimada, horário real e ordem acompanhada com foto. Demonstração fictícia.">
<link rel="icon" href="/assets/img/favicon.ico" sizes="any">
<link rel="icon" type="image/png" sizes="32x32" href="/assets/img/favicon-32.png">
<link rel="apple-touch-icon" href="/assets/img/apple-touch-icon.png">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Archivo:wght@400;700;900&family=Oswald:wght@500;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/site.css">
</head>
<body>
<header class="top"><div class="wrap top-in">
<a class="logo" href="/"><span class="logo-mark">T</span><span><b>TORQUE</b><small>AUTO CENTER</small></span></a>
<button class="burger" aria-expanded="false" aria-label="Abrir menu">Menu</button>
<nav class="main" aria-label="Principal">
<a href="/simulador">Simulador</a><a href="/garagem">Garagem viva</a><a href="/pecas">Peças</a><a href="/compramos-seu-veiculo">Compramos seu veículo</a><a href="/onde-estamos">Onde estamos</a>
<a href="/agendar">Agendar</a><a href="/acompanhar">Acompanhar</a><a href="/painel">Painel</a>
</nav></div></header>
<?php if ($f = take_flash()): ?><div class="wrap"><div class="flash <?= $f[0]==='err'?'err':'' ?>" role="status"><?= e($f[1]) ?></div></div><?php endif; ?>
<main><?= $content ?></main>
<footer><div class="wrap">
<p><strong>TORQUE AUTO CENTER</strong> <span class="demo-tag">Demonstração fictícia</span></p>
<p>Av. das Oficinas, 1000, esquina com Rua do Elevador — Cabo de Santo Agostinho/PE · CEP 54500-000 (endereço demonstrativo) · Seg a sáb, 8h–18h · <a href="/onde-estamos">Ver mapa</a></p>
<p class="social-row"><a href="https://www.instagram.com/" target="_blank" rel="noopener">Instagram @torqueautocenter.demo</a> · <a href="https://www.facebook.com/" target="_blank" rel="noopener">Facebook</a> · <a href="https://www.youtube.com/" target="_blank" rel="noopener">YouTube</a> · <a href="https://www.tiktok.com/" target="_blank" rel="noopener">TikTok</a> <span>(redes demonstrativas)</span></p>
<p>WhatsApp demonstrativo: <a href="https://wa.me/5581999990000?text=Ol%C3%A1%2C%20quero%20agendar%20na%20Torque" target="_blank" rel="noopener">(81) 99999-0000</a> — número fictício para avaliação.</p>
<p><a href="/compramos-seu-veiculo">Compramos seu veículo</a> · <a href="/pecas">Peças injeção e carburado</a> · <a href="/pecas#troca">Deixe a peça velha e ganhe desconto</a></p>
<p><a href="/painel">Painel da oficina (sem senha, para o professor)</a> · <a href="/acompanhar">Área do cliente</a></p>
<p>Torque Auto Center LTDA (empresa fictícia) · CNPJ 00.000.000/0001-00 — número demonstrativo, sem validade fiscal.</p>
</div></footer>
<div class="assist">
<div class="chat" aria-label="Assistente demonstrativo">
<header><strong>Assistente Torque</strong><br><small>Demonstrativo e local — não é IA externa nem atendente humano.</small></header>
<div class="msgs" aria-live="polite"><div class="msg">Fala! Sou o assistente demonstrativo da Torque. Escolhe uma opção:</div></div>
<div class="quick">
<button data-q="Compramos">Compramos seu veículo</button><button data-q="Peças">Peças</button><button data-q="Troca">Troca da base</button><button data-q="Clube">Clube</button><button data-q="Simulador">Simulador</button><button data-q="Garagem">Garagem viva</button><button data-q="Agendar">Agendar</button>
<button data-q="Acompanhar">Acompanhar</button><button data-q="Onde fica">Onde fica</button>
<a class="btn small ghost" href="https://wa.me/5581999990000" target="_blank" rel="noopener">WhatsApp demonstrativo</a>
</div></div>
<button type="button">Assistente</button>
</div>
<nav class="mobilebar"><a href="/simulador">Simular</a><a href="/garagem">Garagem</a><a href="/acompanhar">Acompanhar</a></nav>
<script><?= file_get_contents(dirname(__DIR__) . '/public/assets/js/app.js') /* JS inline: hospedagem pode bloquear .js direto (lição Dominus) */ ?></script>
</body></html>
