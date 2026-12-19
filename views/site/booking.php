<section><div class="wrap" style="max-width:860px">
<p class="eyebrow">Agendamento</p><h2 style="font-size:clamp(36px,6vw,60px)">Reserve seu horário</h2>
<p style="color:var(--mut)">Horários calculados pela duração real do serviço e pela agenda do mecânico compatível. Domingo a oficina fecha.</p>
<?php if (!empty($sim)): ?><div class="flash">Plano <strong><?= e($sim['code']) ?></strong> anexado: <?= e(trim($sim['brand'].' '.$sim['model'])) ?> · <?= number_format((int)$sim['km'],0,',','.') ?> km · faixa <?= money((int)$sim['estimate_min']) ?>–<?= money((int)$sim['estimate_max']) ?> · <?= intdiv((int)$sim['total_mins'],60) ?>h de bancada. A oficina já recebe o plano junto.</div><?php endif; ?>
<form id="booking-form" method="post" action="/agendar" class="panel">
<?= csrf_field() ?><input type="hidden" name="time" value="">
<div class="row"><div><label for="zone">Zona</label><select id="zone" name="zone">
<option value="carro" <?= $zone==='carro'?'selected':'' ?>>CAR ZONE — carro</option>
<option value="moto" <?= $zone==='moto'?'selected':'' ?>>MOTO ZONE — moto</option></select></div>
<div><label for="service">Serviço</label><select id="service" name="service_id" required>
<option value="">Escolha o serviço</option>
<?php foreach ($services as $s): ?><option value="<?= (int)$s['id'] ?>" data-zone="<?= e($s['zone']) ?>" <?= $serviceId===(int)$s['id']?'selected':'' ?>><?= e($s['name']) ?> (<?= (int)$s['duration_minutes'] ?> min)</option><?php endforeach; ?>
</select></div></div>
<div class="row"><div><label for="mechanic">Mecânico</label><select id="mechanic" name="mechanic_id">
<option value="">Qualquer mecânico compatível</option>
<?php foreach ($mechanics as $m): ?><option value="<?= (int)$m['id'] ?>"><?= e($m['name']) ?> — <?= e($m['role']) ?></option><?php endforeach; ?>
</select></div>
<div><label for="date">Data</label><input id="date" type="date" name="date" value="<?= e($prefillDate ?? '') ?>" required min="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d', strtotime('+30 days')) ?>"></div></div>
<label>Horários livres</label><p id="slot-status" aria-live="polite" style="color:var(--mut)">Escolha serviço e data.</p>
<div id="slots" class="slots"></div>
<!-- mechanic_id = mecânico do slot escolhido (preenchido pelo JS); fica depois do select de preferência para valer no POST -->
<input type="hidden" name="mechanic_id" id="slot-mechanic-id" value="">
<div class="row"><div><label for="name">Teu nome</label><input id="name" name="name" required autocomplete="name"></div>
<div><label for="phone">Telefone / WhatsApp</label><input id="phone" name="phone" required inputmode="tel" autocomplete="tel" placeholder="(81) 99999-9999"></div></div>
<div class="row"><div><label for="vehicle">Veículo (marca e modelo)</label><input id="vehicle" name="vehicle" value="<?= !empty($sim) ? e(trim($sim['brand'].' '.$sim['model'])) : '' ?>" placeholder="Ex.: Honda CB 500F"></div>
<div><label for="plate">Placa</label><input id="plate" name="plate" placeholder="ABC1D23"></div></div>
<label for="notes">O que está acontecendo?</label><textarea id="notes" name="notes" rows="3" placeholder="Barulho, luz no painel, revisão vencendo…"><?= !empty($sim) ? e('Plano do simulador ' . $sim['code'] . ' — ' . number_format((int)$sim['km'],0,',','.') . ' km') : '' ?></textarea>
<p><button class="btn" type="submit">Confirmar agendamento</button></p>
<p style="color:var(--mut);font-size:14px">Sem pagamento online e sem preço público. O orçamento vem depois do diagnóstico.</p>
</form></div></section>
