<section><div class="wrap split">
<div><p class="eyebrow">Contato</p><h2 style="font-size:clamp(36px,6vw,60px)">Fala com a oficina</h2>
<p style="color:var(--mut)">Av. das Oficinas, 1000 — Cabo de Santo Agostinho/PE (endereço demonstrativo)<br>
Seg a sáb, 8h às 18h · pausa 12h–13h</p>
<p><a class="btn" href="https://wa.me/5581999990000" target="_blank" rel="noopener">WhatsApp demonstrativo</a></p>
<p style="color:var(--mut);font-size:14px">Número fictício para avaliação do projeto.</p></div>
<form method="post" action="/contato" class="panel"><?= csrf_field() ?>
<input type="text" name="website" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px" aria-hidden="true">
<label for="cname">Nome</label><input id="cname" name="name" required>
<label for="cemail">E-mail</label><input id="cemail" name="email" type="email" required>
<label for="cphone">Telefone (opcional)</label><input id="cphone" name="phone" inputmode="tel">
<label for="cmsg">Mensagem</label><textarea id="cmsg" name="message" rows="5" required></textarea>
<p><button class="btn">Enviar mensagem</button></p></form>
</div></section>
