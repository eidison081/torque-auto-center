<?php /** Mercado Torque: compramos seu veículo + peças injeção/carburado + troca da velha. */ ?>
<section><div class="wrap">
<p class="eyebrow">Compramos seu veículo · carro e moto</p>
<h2 class="big-title">VENDE PRA<br>OFICINA.</h2>
<p style="color:var(--mut);max-width:720px">Informe ano, km e estado: o sistema estima uma faixa demonstrativa na hora e registra sua oferta. A proposta final só depois da avaliação presencial — sem promessa falsa.</p>
<div class="split">
<form method="post" action="/compramos-seu-veiculo" class="panel"><?= csrf_field() ?>
<input type="text" name="website" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px" aria-hidden="true">
<label for="v-name">Teu nome</label><input id="v-name" name="name" required>
<label for="v-phone">Telefone / WhatsApp</label><input id="v-phone" name="phone" inputmode="tel" required>
<div class="zone-toggle" role="radiogroup" aria-label="Tipo de veículo">
<label><input type="radio" name="zone" value="carro" checked><span>🚗 Carro</span></label>
<label><input type="radio" name="zone" value="moto"><span>🏍️ Moto</span></label></div>
<label for="v-brand">Marca</label><input id="v-brand" name="brand" placeholder="Ex.: Honda" required>
<label for="v-model">Modelo</label><input id="v-model" name="model" placeholder="Ex.: Titan 160" required>
<label for="v-year">Ano</label><input id="v-year" name="year" type="number" min="1960" max="<?= date('Y')+1 ?>" required>
<label for="v-km">Km rodados</label><input id="v-km" name="km" type="number" min="0" max="999999" required>
<label for="v-cond">Estado geral</label><select id="v-cond" name="condition">
<option value="excelente">Excelente, revisado</option><option value="bom" selected>Bom, rodando bem</option>
<option value="regular">Regular, precisa de atenção</option><option value="precisa_reparo">Precisa de reparo</option>
<option value="nao_roda">Não roda / parado</option></select>
<label for="v-asking">Quanto você quer? (opcional, R$)</label><input id="v-asking" name="asking" inputmode="decimal" placeholder="Ex.: 12000">
<label for="v-notes">Detalhes (opcional)</label><textarea id="v-notes" name="notes" rows="3" placeholder="Documento, multas, defeitos conhecidos…"></textarea>
<p><button class="btn">Estimar e enviar oferta →</button></p>
</form>
<div>
<?php if (!empty($offer)): ?>
<article class="panel" aria-live="polite"><p class="eyebrow">Oferta registrada · <?= e($offer['code']) ?></p>
<h3><?= e($offer['brand']) ?> <?= e($offer['model']) ?> <?= (int)$offer['year'] ?></h3>
<p style="font-size:28px"><strong><?= money($offer['min_cents']) ?> – <?= money($offer['max_cents']) ?></strong></p>
<p style="color:var(--mut)">Faixa demonstrativa pelo ano, km e estado informados. Traga para a avaliação presencial: documento, chave reserva e histórico mudam a proposta final. Status: <b>nova</b> — a oficina vê no painel.</p>
<p><a class="btn ghost" href="/onde-estamos">Onde trazer →</a></p></article>
<?php else: ?>
<article class="panel"><h3>Como funciona</h3>
<p style="color:var(--mut)">1. Tu estima aqui em 30 segundos.<br>2. A oferta entra no painel da oficina com código.<br>3. Avaliação presencial com checklist e foto.<br>4. Proposta final fechada na hora, ou usa o valor como entrada em serviço/peça.</p>
<p><span class="demo-tag">Demonstração fictícia</span></p></article>
<?php endif; ?>
<article class="panel" style="margin-top:14px"><h3>Também aceitamos na troca</h3>
<p style="color:var(--mut)">Teu veículo parado pode virar crédito em revisão, peça ou outro serviço. E peça velha também vale desconto — olha a <a href="/pecas#troca">troca da base</a>.</p></article>
</div></div></div></section>
