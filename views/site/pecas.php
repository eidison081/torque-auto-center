<?php /** Peças injeção + carburado, reserva com estoque real e troca da peça velha. */ ?>
<section><div class="wrap">
<p class="eyebrow">Balcão de peças · injeção e carburado</p>
<h2 class="big-title">PEÇA CERTA,<br>ESTOQUE REAL.</h2>
<p style="color:var(--mut);max-width:760px">Carro ou moto, injetado ou carburado: confere a aplicação, reserva com baixa no estoque e, se deixar a peça velha, ganha desconto na nova pela troca da base.</p>
<form method="get" action="/pecas" class="panel" role="search">
<label for="p-system">Sistema</label><select id="p-system" name="sistema">
<option value="">Todos</option>
<option value="injecao" <?= ($system??'')==='injecao'?'selected':'' ?>>Injeção eletrônica</option>
<option value="carburado" <?= ($system??'')==='carburado'?'selected':'' ?>>Carburado</option>
<option value="geral" <?= ($system??'')==='geral'?'selected':'' ?>>Geral</option></select>
<label for="p-zone">Veículo</label><select id="p-zone" name="zona">
<option value="">Carro e moto</option>
<option value="carro" <?= ($zone??'')==='carro'?'selected':'' ?>>Carro</option>
<option value="moto" <?= ($zone??'')==='moto'?'selected':'' ?>>Moto</option></select>
<label for="p-q">Buscar peça, aplicação ou código</label><input id="p-q" name="q" value="<?= e($q ?? '') ?>" placeholder="Ex.: bico, carburador, bomba…">
<p><button class="btn">Filtrar peças</button> <a class="btn ghost" href="/pecas">Limpar</a></p>
</form>

<?php if (!empty($reserved)): ?><div class="flash" role="status">Reserva <?= e($reserved['code']) ?>: <?= e($reserved['part']) ?> × <?= (int)$reserved['qty'] ?> guardada para você. Restam <?= (int)$reserved['stock_left'] ?> no estoque.</div><?php endif; ?>
<?php if (!empty($trade)): ?><div class="flash" role="status">Troca <?= e($trade['code']) ?> aprovada na simulação: −<?= (int)$trade['discount_pct'] ?>% = <?= money($trade['credit_cents']) ?> de crédito<?= $trade['part'] ? ' em ' . e($trade['part']) . ', final ' . money($trade['final_cents']) : '' ?>. Traga a peça velha para conferência.</div><?php endif; ?>

<div class="check-grid">
<?php foreach ($parts as $p): ?>
<article class="panel">
<p class="eyebrow"><?= $p['system']==='injecao'?'Injeção':($p['system']==='carburado'?'Carburado':'Geral') ?> · <?= e($p['zone']) ?> · <?= e($p['sku']) ?></p>
<h3><?= e($p['name']) ?></h3>
<p style="color:var(--mut)"><?= e($p['application']) ?></p>
<p><strong><?= money((int)($p['sale_cents'] ?: $p['cost_cents'])) ?></strong> <span style="color:var(--mut)">demonstrativo</span><br>
<?php if ((int)$p['stock'] > 0): ?><span class="badge fire"><?= (int)$p['stock'] ?> em estoque</span><?php else: ?><span class="badge">Encomendar</span><?php endif; ?></p>
<?php if ((int)$p['stock'] > 0): ?>
<form method="post" action="/pecas/reservar"><?= csrf_field() ?>
<input type="hidden" name="part_id" value="<?= (int)$p['id'] ?>">
<label>Nome<input name="name" required></label>
<label>Telefone<input name="phone" inputmode="tel" required></label>
<label>Qtd.<input name="qty" type="number" min="1" max="5" value="1"></label>
<p><button class="btn small">Reservar peça</button></p></form>
<?php endif; ?>
</article>
<?php endforeach; ?>
<?php if (!$parts): ?><p style="color:var(--mut)">Nenhuma peça nesse filtro. Limpa a busca ou fala no balcão.</p><?php endif; ?>
</div>

<section id="troca" style="padding:44px 0 0"><div class="split">
<div><p class="eyebrow">Deixe a velha, pague menos na nova</p>
<h2 style="font-size:clamp(34px,5vw,54px)">TROCA DA BASE:<br>PEÇA VELHA VALE DESCONTO.</h2>
<p style="color:var(--mut)">Reutilizável: <b>−25%</b> · recuperável: <b>−18%</b> · sucata: <b>−8%</b>, crédito até R$ 450. Carburador, bico, bomba, alternador, motor de partida e afins entram na avaliação da bancada. Desconto confirmado depois da conferência da peça.</p></div>
<form method="post" action="/pecas/troca" class="panel"><?= csrf_field() ?>
<label for="t-name">Teu nome</label><input id="t-name" name="name" required>
<label for="t-phone">Telefone</label><input id="t-phone" name="phone" inputmode="tel" required>
<label for="t-part">Peça nova que você quer</label><select id="t-part" name="part_id">
<option value="0">Outra / ainda não sei</option>
<?php foreach ($allParts as $p): ?><option value="<?= (int)$p['id'] ?>"><?= e($p['name']) ?> — <?= money((int)($p['sale_cents'] ?: $p['cost_cents'])) ?></option><?php endforeach; ?>
</select>
<label for="t-cat">Peça velha que você vai deixar</label><input id="t-cat" name="category" placeholder="Ex.: carburador antigo da Titan">
<label for="t-cond">Estado da peça velha</label><select id="t-cond" name="condition">
<option value="reutilizavel">Reutilizável (−25%)</option>
<option value="recuperavel" selected>Recuperável (−18%)</option>
<option value="sucata">Sucata (−8%)</option></select>
<p><button class="btn">Calcular meu desconto →</button></p>
</form></div></section>
</div></section>
