<section><div class="wrap">
<p class="eyebrow">Sistema que faz · diagnóstico guiado</p>
<h2 class="big-title">QUE BARULHO<br>É ESSE?</h2>
<p class="lead">Marca os sintomas: o sistema cruza as regras da oficina, ranqueia as causas prováveis, diz a urgência e já aponta o serviço certo. Sem chute, sem “traz aqui que a gente vê”.</p>

<div class="split" style="margin-top:28px">
<form method="post" action="/diagnostico" class="panel"><?= csrf_field() ?>
<h3>Diagnóstico por sintomas</h3>
<label>Zona</label>
<select name="zone"><option value="carro" <?= ($input['zone']??'')==='carro'?'selected':'' ?>>Carro</option><option value="moto" <?= ($input['zone']??'')==='moto'?'selected':'' ?>>Moto</option></select>
<?php $symLabels=['barulho_freio'=>'Barulho ao frear','pedal_mole'=>'Pedal/manete mole','vibracao'=>'Vibração','nao_liga'=>'Não liga','falhando'=>'Falha/engasga','superaquece'=>'Superaquece','fumaca'=>'Fumaça','puxa_lado'=>'Puxa pro lado','corrente'=>'Corrente estalando (moto)','luz_painel'=>'Luz no painel','ar_fraco'=>'Ar fraco (carro)','cheiro'=>'Cheiro estranho']; ?>
<div class="sym-grid">
<?php foreach ($symLabels as $k=>$label): ?>
<label class="sym"><input type="checkbox" name="symptoms[]" value="<?= $k ?>" <?= in_array($k,(array)($input['symptoms']??[]),true)?'checked':'' ?>> <?= e($label) ?></label>
<?php endforeach; ?>
</div>
<p><button class="btn">Diagnosticar</button></p>
</form>

<div class="panel">
<h3>Quiz do barulho <span class="demo-tag">som sintetizado no navegador</span></h3>
<p style="color:var(--mut)">Ouve cada som e diz o que é. Cinco sons, um ouvido.</p>
<form method="post" action="/quiz-barulho"><?= csrf_field() ?>
<?php $quiz=[['chiado','Som 1 — chiado agudo',['freio'=>'Pastilha de freio','suspensao'=>'Suspensão','correia'=>'Correia']],
['batida','Som 2 — batida seca',['freio'=>'Freio','suspensao'=>'Amortecedor/bucha','direcao'=>'Direção']],
['assobio','Som 3 — assobio subindo',['correia'=>'Correia/rolamento','rolamento'=>'Rolamento de roda','freio'=>'Freio']],
['estalo','Som 4 — estalo ao virar',['direcao'=>'Homocinética/direção','suspensao'=>'Amortecedor','correia'=>'Correia']],
['ronco','Som 5 — ronco com velocidade',['rolamento'=>'Rolamento de roda','freio'=>'Freio','correia'=>'Correia']]]; ?>
<?php foreach ($quiz as [$key,$label,$opts]): ?>
<div class="quiz-row"><button type="button" class="btn small ghost" data-noise="<?= $key ?>">▶ Ouvir</button>
<label style="flex:1"><?= e($label) ?><select name="<?= $key ?>" required><option value="">Escolhe uma opção…</option><?php foreach ($opts as $v=>$t): ?><option value="<?= $v ?>"><?= e($t) ?></option><?php endforeach; ?></select></label></div>
<?php endforeach; ?>
<p><button class="btn">Ver meu ouvido</button></p>
</form>
<?php if (!empty($quizResult)): ?>
<div class="result-box"><b><?= (int)$quizResult['score'] ?>/<?= (int)$quizResult['total'] ?> — <?= e($quizResult['title']) ?></b>
<?php foreach ($quizResult['detail'] as $d): ?><p><?= $d['right']?'✅':'❌' ?> <?= e($d['label']) ?>: <?= e($d['answer']) ?></p><?php endforeach; ?></div>
<?php endif; ?>
</div>
</div>

<?php if (!empty($diag)): ?>
<div class="panel" style="margin-top:26px">
<span class="badge fire"><?= e($diag['code']) ?></span>
<h3 style="font-size:32px;margin-top:10px"><?= e($diag['verdict']) ?></h3>
<?php foreach ($diag['causes'] as $c): ?>
<article class="cause urg-<?= e($c['urgency']) ?>">
<div><strong><?= e($c['cause']) ?></strong> <span class="badge"><?= e($c['urgency']) ?></span>
<p><?= e($c['why']) ?></p></div>
<?php if ($c['service_id']): ?><a class="btn small" href="/agendar?zona=<?= e($diag['zone']) ?>&servico=<?= (int)$c['service_id'] ?>">Agendar <?= e($c['service_name']) ?></a><?php endif; ?>
</article>
<?php endforeach; ?>
<p style="color:var(--mut)">Diagnóstico demonstrativo por regras — a confirmação é na bancada, com medição e foto.</p>
</div>
<?php endif; ?>
</div></section>
