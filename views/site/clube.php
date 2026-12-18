<section><div class="wrap">
<p class="eyebrow">Clube Torque · pontos · indicação · preço dinâmico</p>
<h2 class="big-title">QUEM VOLTA,<br>GANHA.</h2>
<div class="kpis" style="grid-template-columns:repeat(4,1fr);margin-top:26px">
<div class="kpi"><span>Teus pontos (demo)</span><b><?= number_format($club['points'],0,',','.') ?></b></div>
<div class="kpi"><span>Nível</span><b><?= e($club['level']) ?></b></div>
<div class="kpi"><span>Crédito disponível</span><b><?= money($club['credit_cents']) ?></b></div>
<div class="kpi"><span>Próximo nível</span><b><?= $club['next_at'] ? number_format($club['next_at'],0,',','.') . ' pts' : 'topo' ?></b></div>
</div>
<div class="split" style="margin-top:26px">
<div class="panel"><h3>Como funciona</h3>
<p>1 ponto por R$1 pago. 100 pontos = R$1 de crédito, teto de R$45 por ordem — crédito só do banco, nunca do navegador.</p>
<p>Teu código de indicação: <b class="code-big"><?= e($club['referral_code'] ?? '—') ?></b></p>
<p style="color:var(--mut)">Amigo indicado ganha 15% na primeira ordem; tu ganha 200 pontos. Um uso por telefone, sem autoindicação — validado no servidor.</p></div>
<form method="post" action="/clube/indicar" class="panel"><?= csrf_field() ?>
<h3>Recebeu uma indicação?</h3>
<label>Código de quem indicou</label><input name="code" required placeholder="Ex.: TORQUE0001">
<label>Teu telefone</label><input name="phone" required inputmode="tel" placeholder="(81) 99999-9999">
<p><button class="btn">Ativar meus 15%</button></p></form>
</div>
<div class="panel" style="margin-top:26px"><h3>Preço dinâmico transparente</h3>
<p>Fora de pico com agenda folgada, desconto de verdade. Horário nobre: preço de tabela. <b>Nunca acima da tabela.</b></p>
<form method="get" action="/clube" class="inline-form">
<label>Data <input type="date" name="data" value="<?= e($dyn['date']) ?>"></label>
<label>Hora <input type="time" name="hora" value="<?= e($dyn['time']) ?>"></label>
<button class="btn small">Consultar</button></form>
<p class="result-box"><b><?= e($dyn['label']) ?></b> · ocupação <?= (int)$dyn['occupancy_pct'] ?>%</p>
</div>
</div></section>
