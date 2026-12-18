<section><div class="wrap">
<p class="eyebrow">Teia de fluxo · o assistente obedece</p>
<h2 class="big-title">A TEIA<br>DO FLUXO</h2>
<p class="lead">Arrasta os blocos, edita a mensagem e salva — o assistente passa a responder com o texto novo. Variáveis: <code>{nome}</code> <code>{servico}</code> <code>{horario}</code>.</p>
<div class="teia-board" id="teia-board">
<svg class="teia-lines" aria-hidden="true"></svg>
<?php foreach ($blocks as $b): ?>
<article class="teia-block" data-id="<?= (int)$b['id'] ?>" style="left:<?= (int)$b['x'] ?>px;top:<?= (int)$b['y'] ?>px">
<header><?= e($b['title']) ?> <small><?= e($b['slug']) ?></small></header>
<form method="post" action="/teia/salvar"><?= csrf_field() ?>
<input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
<input type="hidden" name="x" value="<?= (int)$b['x'] ?>"><input type="hidden" name="y" value="<?= (int)$b['y'] ?>">
<textarea name="message" rows="3"><?= e($b['message']) ?></textarea>
<button class="btn small">Salvar bloco</button>
</form>
</article>
<?php endforeach; ?>
</div>
<p style="color:var(--mut)">Edição persiste no banco entre requisições. Demonstração aberta para o professor — em produção, esta tela pede login.</p>
</div></section>
