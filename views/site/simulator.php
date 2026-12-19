<section class="sim-hero"><div class="wrap">
<p class="eyebrow">Simulador de revisão · o sistema decide, você aprova</p>
<h2 class="sim-title">Quanto falta<br>para sua máquina<br><em>quebrar?</em></h2>
<p class="sim-lead">Informa km, uso e sintomas. O sistema monta o plano item a item, confere peça no estoque real, soma o tempo de bancada, estima a faixa e já mostra horário livre de verdade. Sem falar com representante.</p>
</div></section>
<?php $takeSet=['moto-depois','pintura','carro-conserto']; $takeKicker='O depois · takes ilustrativos'; $takeTitle='É assim que<br><em>ela volta.</em>'; include __DIR__ . '/takes.php'; ?>
<section style="padding-top:10px"><div class="wrap sim-grid">
<form method="post" action="/simulador" class="panel sim-form" id="sim-form"><?= csrf_field() ?>
<div class="zone-toggle" role="radiogroup" aria-label="Tipo de veículo">
<label><input type="radio" name="zone" value="carro" <?= ($input['zone']??'carro')==='carro'?'checked':'' ?>><span>🚗 Carro</span></label>
<label><input type="radio" name="zone" value="moto" <?= ($input['zone']??'')==='moto'?'checked':'' ?>><span>🏍️ Moto</span></label>
</div>
<div class="row"><div><label for="brand">Marca</label><input id="brand" name="brand" value="<?= e($input['brand']??'') ?>" placeholder="Honda, Toyota…"></div>
<div><label for="model">Modelo</label><input id="model" name="model" value="<?= e($input['model']??'') ?>" placeholder="CB 500F, Corolla…"></div></div>
<div class="row"><div><label for="year">Ano</label><input id="year" name="year" type="number" min="1990" max="2030" value="<?= e($input['year']??'') ?>" placeholder="2022"></div>
<div><label for="usage">Como você usa?</label><select id="usage" name="usage">
<option value="urbano" <?= ($input['usage']??'')==='urbano'?'selected':'' ?>>Cidade / dia a dia</option>
<option value="estrada" <?= ($input['usage']??'')==='estrada'?'selected':'' ?>>Estrada / viagem</option>
<option value="pesado" <?= ($input['usage']??'')==='pesado'?'selected':'' ?>>Pesado: entrega, app, trilha</option></select></div></div>
<label for="km">Quilometragem atual: <b id="km-out"><?= number_format((int)($input['km']??30000),0,',','.') ?> km</b></label>
<input id="km" type="range" min="1000" max="200000" step="500" value="<?= (int)($input['km']??30000) ?>">
<div class="row"><div><label for="km-num">Km exato</label><input id="km-num" name="km" type="number" min="0" max="999999" value="<?= (int)($input['km']??30000) ?>"></div>
<div><label for="last_km">Km da última revisão</label><input id="last_km" name="last_km" type="number" min="0" max="999999" value="<?= (int)($input['last_km']??0) ?>" placeholder="0 se não lembra"></div></div>
<fieldset class="symptoms"><legend>Algum sintoma?</legend>
<?php foreach (['carro','moto'] as $z): ?>
<div class="sym-zone" data-zone="<?= $z ?>" <?= ($input['zone']??'carro')!==$z?'hidden':'' ?>>
<?php foreach (\Torque\Services\RevisionService::symptomOptions($z) as $key=>$label): ?>
<label class="check"><input type="checkbox" name="symptoms[]" value="<?= e($key) ?>" <?= in_array($key,(array)($input['symptoms']??[]),true)?'checked':'' ?>> <?= e($label) ?></label>
<?php endforeach; ?></div>
<?php endforeach; ?></fieldset>
<p><button class="btn sim-go" type="submit">Montar meu plano →</button></p>
<p class="sim-note">Faixa estimada demonstrativa. O orçamento fechado nasce do diagnóstico com foto — e você aprova no celular antes de qualquer troca.</p>
</form>

<div class="sim-result" aria-live="polite">
<?php if (!$plan): ?>
<div class="panel sim-empty">
<p class="story-kicker">Exemplo do que sai daqui</p>
<ul class="sim-teaser">
<li><b>Plano item a item</b> — agora × próxima revisão, com o porquê de cada item</li>
<li><b>Peça conferida</b> — em estoque ou encomendar, direto do estoque da oficina</li>
<li><b>Tempo de bancada</b> somado e <b>faixa estimada</b> sem surpresa</li>
<li><b>Horário real</b> livre na agenda do mecânico compatível</li>
</ul>
<p style="color:var(--mut)">Preenche do lado e aperta o botão. Leva 20 segundos.</p>
</div>
<?php else: $now=array_filter($plan['items'],fn($i)=>$i['urgency']==='agora'); $next=array_filter($plan['items'],fn($i)=>$i['urgency']!=='agora'); ?>
<div class="panel plan">
<div class="plan-head">
<div><span class="badge fire"><?= e($code) ?></span> <span class="demo-tag">Plano demonstrativo</span>
<h3><?= e(trim(($input['brand']??'').' '.($input['model']??'')) ?: ($plan['zone']==='moto'?'Tua moto':'Teu carro')) ?> · <?= number_format($plan['km'],0,',','.') ?> km</h3>
<p style="color:var(--mut)"><?= number_format($plan['since'],0,',','.') ?> km desde a última revisão · uso <?= e($plan['usage']) ?></p></div>
<div class="health" role="img" aria-label="Saúde estimada <?= (int)$plan['health'] ?> de 100">
<svg viewBox="0 0 120 120"><circle class="h-bg" cx="60" cy="60" r="52"/><circle class="h-fg" cx="60" cy="60" r="52" stroke-dasharray="<?= round(326.7*$plan['health']/100) ?> 326.7"/></svg>
<b><?= (int)$plan['health'] ?></b><small>saúde<br>estimada</small></div>
</div>
<h4 class="plan-h now">Fazer agora</h4>
<?php foreach ($now as $it): ?>
<div class="plan-item now"><div><strong><?= e($it['name']) ?></strong><p><?= e($it['why']) ?></p>
<span class="pill <?= $it['stock']!==null && $it['stock']<=0 ? 'warn-pill':'fire' ?>"><?= e($it['stock_label']) ?></span>
<span class="pill"><?= (int)$it['mins'] ?> min</span></div>
<b><?= $it['max']>0 ? money($it['min']).'–'.money($it['max']) : 'incluso' ?></b></div>
<?php endforeach; ?>
<?php if ($next): ?><h4 class="plan-h">Na próxima (até <?= number_format($plan['next_km'],0,',','.') ?> km)</h4>
<?php foreach ($next as $it): ?>
<div class="plan-item"><div><strong><?= e($it['name']) ?></strong><p>Vence por volta dos <?= number_format($it['due_km'],0,',','.') ?> km. <?= e($it['why']) ?></p>
<span class="pill"><?= e($it['stock_label']) ?></span></div><b><?= $it['max']>0 ? money($it['min']).'–'.money($it['max']) : 'incluso' ?></b></div>
<?php endforeach; endif; ?>
<div class="kpis plan-kpis">
<div class="kpi"><span>Tempo de bancada</span><b><?= intdiv($plan['total_mins'],60) ?>h<?= $plan['total_mins']%60 ? str_pad((string)($plan['total_mins']%60),2,'0',STR_PAD_LEFT) : '' ?></b></div>
<div class="kpi"><span>Faixa estimada</span><b class="kpi-money"><?= money($plan['estimate_min']) ?>–<?= money($plan['estimate_max']) ?></b></div>
<div class="kpi"><span>Próxima revisão</span><b><?= number_format($plan['next_km'],0,',','.') ?> km</b></div>
</div>
<h4 class="plan-h">Horário livre de verdade</h4>
<?php if ($plan['slots']): ?><div class="slots">
<?php foreach ($plan['slots'] as $s): ?>
<a class="slot slot-link" href="/agendar?zona=<?= e($plan['zone']) ?>&amp;servico=<?= (int)$plan['service_id'] ?>&amp;sim=<?= e($code) ?>&amp;data=<?= e($s['date']) ?>"><?= e($s['date_label']) ?> · <?= e($s['time']) ?> · <?= e(explode(' ',$s['mechanic'])[0]) ?></a>
<?php endforeach; ?></div>
<p style="color:var(--mut)">Toque em um horário: o plano <?= e($code) ?> vai junto para o agendamento.</p>
<?php else: ?><p style="color:var(--mut)">Agenda cheia nos próximos dias — <a href="/agendar?zona=<?= e($plan['zone']) ?>&amp;servico=<?= (int)$plan['service_id'] ?>&amp;sim=<?= e($code) ?>">escolhe outra data</a>.</p><?php endif; ?>
</div>
<?php endif; ?>
</div>
</div></section>
