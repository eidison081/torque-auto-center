<section><div class="wrap">
<p class="eyebrow">Empresas · manutenção de frota</p>
<h2 class="big-title">TUA FROTA<br>SEM PARAR.</h2>
<p class="lead">Cada veículo com km, próxima revisão e alerta antes de vencer — por data ou por km, o que chegar primeiro.</p>
<div class="table-wrap" style="margin-top:26px"><table>
<tr><th>Empresa</th><th>Veículo</th><th>Placa</th><th>Km</th><th>Próxima revisão</th><th>Status</th><th>Atualizar</th></tr>
<?php foreach ($fleet as $f): ?>
<tr><td><?= e($f['company']) ?></td><td><?= e($f['model']) ?> (<?= e($f['zone']) ?>)</td><td><?= e($f['plate']) ?></td>
<td><?= number_format((int)$f['km'],0,',','.') ?></td>
<td><?= number_format((int)$f['next_service_km'],0,',','.') ?> km · <?= date('d/m/Y',strtotime($f['next_service_date'])) ?><br><small>faltam <?= number_format(max(0,$f['km_left']),0,',','.') ?> km / <?= max(0,$f['days_left']) ?> dias</small></td>
<td><span class="badge <?= $f['alert']==='vencendo'?'fire':'ok' ?>"><?= $f['alert']==='vencendo'?'⚠ vencendo':'em dia' ?></span></td>
<td>
<form method="post" action="/frota/km" class="inline-form" style="gap:6px"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$f['id'] ?>">
<input name="km" type="number" min="<?= (int)$f['km'] ?>" value="<?= (int)$f['km'] ?>" required style="width:110px;padding:7px" aria-label="Km atual de <?= e($f['plate']) ?>">
<button class="btn small ghost">Atualizar km</button></form>
<form method="post" action="/frota/manutencao" class="inline-form" style="gap:6px;margin-top:6px"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$f['id'] ?>">
<input name="km" type="number" min="<?= (int)$f['km'] ?>" value="<?= (int)$f['km'] ?>" required style="width:110px;padding:7px" aria-label="Km da manutenção de <?= e($f['plate']) ?>">
<button class="btn small">Registrar manutenção</button></form>
</td></tr>
<?php endforeach; ?>
</table></div>
<form method="post" action="/frota" class="panel" style="margin-top:26px"><?= csrf_field() ?>
<h3>Adicionar veículo à frota</h3>
<div class="form-grid">
<label>Empresa <input name="company" required></label>
<label>Modelo <input name="model" required placeholder="Ex.: Fiat Strada"></label>
<label>Placa <input name="plate" required placeholder="ABC1D23"></label>
<label>Zona <select name="zone"><option value="carro">Carro</option><option value="moto">Moto</option></select></label>
<label>Km atual <input name="km" type="number" min="1" required></label>
</div>
<p><button class="btn">Cadastrar e monitorar</button></p>
<p style="color:var(--mut)">Próxima revisão automática: +10.000 km ou 6 meses.</p>
</form>
</div></section>
