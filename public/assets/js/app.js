(function(){
"use strict";
// Hero: toque longo não abre menu da imagem (callout/drag/contextmenu)
var heroSec=document.querySelector('.mega-hero');
if(heroSec){['contextmenu','dragstart','selectstart'].forEach(function(ev){heroSec.addEventListener(ev,function(e){e.preventDefault();});});}
var burger=document.querySelector('.burger'),nav=document.querySelector('nav.main');
if(burger&&nav)burger.addEventListener('click',function(){var o=nav.classList.toggle('open');burger.setAttribute('aria-expanded',o);});
// Agendamento: horários reais da API, descarta resposta antiga
var form=document.getElementById('booking-form');
if(form){
 var zone=form.querySelector('[name=zone]'),service=form.querySelector('[name=service_id]'),mech=document.getElementById('mechanic'),
 date=form.querySelector('[name=date]'),slots=document.getElementById('slots'),timeInput=form.querySelector('[name=time]'),
 mechInput=form.querySelector('input[type=hidden][name=mechanic_id]'),status=document.getElementById('slot-status'),ctrl=null;
 function filterServices(){Array.prototype.forEach.call(service.options,function(o){o.hidden=o.dataset.zone&&o.dataset.zone!==zone.value;});
  if(service.selectedOptions[0]&&service.selectedOptions[0].hidden)service.value='';}
 function load(){
  timeInput.value='';mechInput.value='';slots.innerHTML='';
  if(!service.value||!date.value){status.textContent='Escolha serviço e data para ver os horários.';return;}
  if(ctrl)ctrl.abort();ctrl=new AbortController();status.textContent='Buscando horários…';
  var q=new URLSearchParams({service_id:service.value,date:date.value});
  if(mech.value)q.set('mechanic_id',mech.value);
  fetch('/api/horarios?'+q,{signal:ctrl.signal}).then(function(r){if(!r.ok)throw new Error();return r.json();})
  .then(function(data){status.textContent=data.slots.length?data.slots.length+' horários livres':'Nenhum horário livre nesse dia.';
   data.slots.forEach(function(s){var b=document.createElement('button');b.type='button';b.className='slot';b.textContent=s.time+' · '+s.mechanic.split(' ')[0];
    b.setAttribute('aria-pressed','false');b.addEventListener('click',function(){
     slots.querySelectorAll('.slot').forEach(function(x){x.setAttribute('aria-pressed','false')});
     b.setAttribute('aria-pressed','true');timeInput.value=s.time;mechInput.value=s.mechanic_id;});slots.appendChild(b);});})
  .catch(function(e){if(e.name!=='AbortError')status.textContent='Não foi possível buscar horários. Tenta de novo.';});
 }
 zone.addEventListener('change',function(){filterServices();load();});
 [service,mech,date].forEach(function(el){el.addEventListener('change',load);});
 filterServices();load();
 form.addEventListener('submit',function(e){if(!timeInput.value||!mechInput.value){e.preventDefault();status.textContent='Escolha um horário antes de confirmar.';slots.scrollIntoView({behavior:'smooth'});}});
}
// Assistente demonstrativo local (não é IA externa nem atendente humano)
// Mensagens vêm da teia: window.TORQUE_FLOW = {slug: message} injetado pelo layout;
// sem ele (ou slug ausente) usa as respostas locais abaixo. Variáveis {nome}
// {servico} {horario} vêm de window.TORQUE_CLIENT quando existir.
var assist=document.querySelector('.assist');
if(assist){
 var btn=assist.querySelector(':scope > button'),chat=assist.querySelector('.chat'),msgs=chat.querySelector('.msgs');
 if(!chat.id)chat.id='torque-chat';
 btn.setAttribute('aria-expanded','false');btn.setAttribute('aria-controls',chat.id);
 function setOpen(open){chat.classList.toggle('open',open);btn.setAttribute('aria-expanded',open?'true':'false');}
 btn.addEventListener('click',function(){setOpen(!chat.classList.contains('open'));});
 document.addEventListener('keydown',function(e){
  if(e.key==='Escape'&&chat.classList.contains('open')){setOpen(false);btn.focus();}});
 function fill(t){
  var c=window.TORQUE_CLIENT||{};
  var v={nome:c.nome||c.name||'',servico:c.servico||c.service||'',horario:c.horario||c.time||''};
  var out=String(t);
  if(!v.nome)out=out.replace(/,\s*\{nome\}/g,'').replace(/\{nome\},?\s*/g,'');
  if(!v.servico)out=out.replace(/\b(?:teu|tua|seu|sua|o|a|do|da|de)\s+\{servico\}/gi,'').replace(/\{servico\}/g,'');
  if(!v.horario)out=out.replace(/(?:^|\s)(?:às|as|em|para)\s+\{horario\}/gi,'').replace(/\{horario\}/g,'');
  out=out.replace(/\{(nome|servico|horario)\}/g,function(m,k){return v[k];});
  out=out.replace(/\s+([,.!?;:])/g,'$1').replace(/([.!?])\s*\./g,'$1').replace(/\s{2,}/g,' ').replace(/^[\s,;:—-]+/,'').trim();
  return out.charAt(0).toUpperCase()+out.slice(1);
 }
 function say(t,me){var d=document.createElement('div');d.className='msg'+(me?' me':'');d.textContent=me?t:fill(t);msgs.appendChild(d);msgs.scrollTop=msgs.scrollHeight;}
 var answers={
  'Horários':'Funcionamos seg a sáb, 8h às 18h, com pausa das 12h às 13h. Domingo a oficina descansa.',
  'Simulador':'Em Simulador, informe km, uso e sintomas: o sistema monta o plano, confere peça no estoque e mostra horário livre.',
  'Garagem':'Na Garagem viva você vê os elevadores agora: etapa, mecânico e progresso de cada veículo.',
  'Agendar':'Toca em Agendar, escolhe CAR ZONE ou MOTO ZONE, serviço, dia e horário. Ou simula antes e o plano vai junto.',
  'Acompanhar':'Em Acompanhar, entra com o código da ordem + telefone, ou usa a demonstração em um clique.',
  'Compramos':'Compramos carro e moto: em Compramos seu veículo, informa ano, km e estado e recebe a faixa estimada na hora.',
  'Peças':'No balcão de Peças tem injeção e carburado com estoque real. Reserve e a baixa acontece na hora.',
  'Troca':'Deixa a peça velha e ganha desconto na nova: reutilizável −25%, recuperável −18%, sucata −8%.',
  'Clube':'No Clube Torque, cada R$1 pago vira 1 ponto. Indique um amigo: ele ganha 15% e você ganha 200 pontos.',
  'Onde fica':'Av. das Oficinas, 1000 — Cabo de Santo Agostinho/PE (demonstrativo). Mapa e redes em Onde estamos.'};
 var slugs={'Clube':'clube','Simulador':'simulador','Garagem':'garagem','Agendar':'agendar',
  'Acompanhar':'acompanhar','Compramos':'compramos','Peças':'pecas','Troca':'troca',
  'Onde fica':'onde-fica','Horários':'horarios'};
 function flowMsg(slug){
  var flow=window.TORQUE_FLOW;
  if(!flow||typeof flow!=='object')return null;
  var m=flow[slug];
  if(typeof m==='string'&&m.trim())return m;
  if(m&&typeof m.message==='string'&&m.message.trim())return m.message;
  return null;
 }
 var hello=flowMsg('saudacao'),first=msgs.querySelector('.msg');
 if(hello&&first)first.textContent=fill(hello);
 chat.querySelectorAll('[data-q]').forEach(function(b){b.addEventListener('click',function(){
  var q=b.dataset.q;say(q,true);
  var slug=slugs[q]||q.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'').replace(/\s+/g,'-');
  setTimeout(function(){say(flowMsg(slug)||answers[q]||'Não entendi. Tenta uma das opções ou o WhatsApp demonstrativo.');},250);});});
}
})();

// Home BIG: reveal no scroll + contagem dos números (respeita reduced-motion)
(function(){
"use strict";
var els=document.querySelectorAll('.reveal');
var reduced=window.matchMedia&&window.matchMedia('(prefers-reduced-motion: reduce)').matches;
function count(el){
 var target=parseInt(el.getAttribute('data-count'),10)||0;
 if(reduced){el.textContent=target;return;}
 var start=null;
 function tick(ts){if(!start)start=ts;var p=Math.min(1,(ts-start)/1100);el.textContent=Math.round(target*(1-Math.pow(1-p,3)));if(p<1)requestAnimationFrame(tick);}
 requestAnimationFrame(tick);
}
if(!('IntersectionObserver' in window)||reduced){els.forEach(function(e){e.classList.add('in');});document.querySelectorAll('[data-count]').forEach(count);return;}
var io=new IntersectionObserver(function(entries){entries.forEach(function(en){if(en.isIntersecting){en.target.classList.add('in');io.unobserve(en.target);}});},{threshold:.16});
els.forEach(function(e){io.observe(e);});
var cio=new IntersectionObserver(function(entries){entries.forEach(function(en){if(en.isIntersecting){count(en.target);cio.unobserve(en.target);}});},{threshold:.5});
document.querySelectorAll('[data-count]').forEach(function(e){cio.observe(e);});
})();

// Home CINEMA v3: preloader, parallax, faíscas, cursor/magnético, RPM, horizontal
(function(){
"use strict";
var reduced=window.matchMedia&&window.matchMedia('(prefers-reduced-motion: reduce)').matches;
var fine=window.matchMedia&&window.matchMedia('(pointer: fine)').matches;
// Preloader: sai rápido, nunca trava a página
var pre=document.getElementById('preloader');
if(pre){var kill=function(){pre.classList.add('done');setTimeout(function(){pre.remove();},520);};
 if(reduced)kill();else{window.addEventListener('load',function(){setTimeout(kill,650);});setTimeout(kill,1900);}}
// Cursor anel + hover magnético (só mouse)
var ring=document.getElementById('cursor-ring');
if(ring&&fine&&!reduced){
 var rx=innerWidth/2,ry=innerHeight/2,tx=rx,ty=ry;
 addEventListener('mousemove',function(e){tx=e.clientX;ty=e.clientY;ring.classList.add('on');});
 (function loop(){rx+=(tx-rx)*.16;ry+=(ty-ry)*.16;ring.style.transform='translate('+(rx-17)+'px,'+(ry-17)+'px)';requestAnimationFrame(loop);})();
 document.querySelectorAll('a,button').forEach(function(el){
  el.addEventListener('mouseenter',function(){ring.classList.add('hot');});
  el.addEventListener('mouseleave',function(){ring.classList.remove('hot');});});
 document.querySelectorAll('.magnetic').forEach(function(el){
  el.addEventListener('mousemove',function(e){var r=el.getBoundingClientRect();
   el.style.transform='translate('+((e.clientX-r.left-r.width/2)*.22)+'px,'+((e.clientY-r.top-r.height/2)*.32)+'px)';});
  el.addEventListener('mouseleave',function(){el.style.transform='';});});
}
// Parallax em camadas: mouse no hero + scroll nas seções
var layers=document.querySelectorAll('.layer[data-depth]');
if(layers.length&&!reduced){
 var mx=0,my=0,raf=null;
 function paint(){raf=null;var vh=innerHeight;
  layers.forEach(function(el){var d=parseFloat(el.dataset.depth)||0,r=el.parentElement.getBoundingClientRect();
   if(r.bottom<-80||r.top>vh+80)return;
   var prog=(r.top+r.height/2-vh/2)/vh;
   var x=(el.closest('#hero')?mx*d/14:0),y=prog*d*-1.6+(el.closest('#hero')?my*d/18:0);
   var base=el.classList.contains('bg')?' scale(1.12)':'';
   el.style.transform='translate3d('+x.toFixed(1)+'px,'+y.toFixed(1)+'px,0)'+base;});}
 function ask(){if(!raf)raf=requestAnimationFrame(paint);}
 addEventListener('scroll',ask,{passive:true});addEventListener('resize',ask);
 var hero=document.getElementById('hero');
 if(hero&&fine)hero.addEventListener('mousemove',function(e){mx=(e.clientX/innerWidth-.5)*2;my=(e.clientY/innerHeight-.5)*2;ask();});
 paint();
}
// Faíscas em canvas (burst ao acelerar)
var cv=document.getElementById('sparks'),burst=0;
if(cv&&!reduced){
 var ctx=cv.getContext('2d'),parts=[],W=0,H=0;
 function size(){W=cv.width=cv.offsetWidth;H=cv.height=cv.offsetHeight;}
 size();addEventListener('resize',size);
 function spawn(n,hot){for(var i=0;i<n;i++)parts.push({x:Math.random()*W,y:H+6,vx:(Math.random()-.5)*(hot?3.4:1.2),vy:-(1+Math.random()*(hot?5.5:2.6)),life:1,decay:.004+Math.random()*.01,r:.8+Math.random()*(hot?2.6:1.8)});}
 (function tick(){ctx.clearRect(0,0,W,H);
  if(parts.length<(innerWidth<760?42:90))spawn(burst>0?7:2,burst>0);
  if(burst>0)burst--;
  parts=parts.filter(function(p){return p.life>0&&p.y>-12;});
  parts.forEach(function(p){p.x+=p.vx+Math.sin(p.y*.02)*.5;p.y+=p.vy;p.life-=p.decay;
   ctx.beginPath();ctx.arc(p.x,p.y,p.r,0,6.283);
   ctx.fillStyle='rgba(255,'+Math.round(120+110*p.life)+',30,'+(p.life*.9)+')';
   ctx.shadowColor='#ff6a00';ctx.shadowBlur=9;ctx.fill();});
  requestAnimationFrame(tick);})();
}
// RPM interativo: segura pra acelerar, solta e cai pra marcha lenta.
// Som REAL de motor (gravação enviada pelo dono, loop de 3s do giro alto em
// /assets/audio/motor-acelera.mp3) via WebAudio: o playbackRate segue o RPM
// da agulha (0.55 na lenta -> 1.25 no corte) e o volume acompanha a carga.
// Pré-carrega quando o botão entra na tela; só toca no gesto do usuário.
// Reduced-motion: sem tremida/faísca extra e volume menor.
var btn=document.getElementById('rpm-btn'),needle=document.getElementById('rpm-needle'),
    val=document.getElementById('rpm-val'),heroEl=document.getElementById('hero');
if(btn&&needle&&val){
 var rpm=900,holding=false,bars=document.querySelectorAll('.rpm-bars i');
 var AC=window.AudioContext||window.webkitAudioContext,actx=null,eng=null,engBuf=null,engLoading=false;
 function engineLoad(){
  if(!AC||engBuf||engLoading)return;engLoading=true;
  if(!actx)actx=new AC();
  fetch('/assets/audio/motor-acelera.mp3').then(function(r){
   if(!r.ok)throw new Error(r.status);return r.arrayBuffer();
  }).then(function(ab){return actx.decodeAudioData(ab);})
  .then(function(buf){engBuf=buf;if(holding)engineStart();})
  .catch(function(){engLoading=false;});
 }
 function engineStart(){
  if(!AC)return;
  if(!actx)actx=new AC();
  if(actx.state==='suspended')actx.resume();
  if(!engBuf){engineLoad();return;}
  if(eng)return;
  var master=actx.createGain();master.gain.value=0;
  var comp=actx.createDynamicsCompressor();
  comp.threshold.value=-16;comp.ratio.value=6;
  master.connect(comp);comp.connect(actx.destination);
  var lp=actx.createBiquadFilter();lp.type='lowpass';lp.frequency.value=900;lp.Q.value=.7;
  lp.connect(master);
  var src=actx.createBufferSource();src.buffer=engBuf;src.loop=true;
  // pula priming/padding do MP3 pra o loop não clicar
  src.loopStart=0.055;src.loopEnd=Math.max(0.2,engBuf.duration-0.055);
  src.connect(lp);src.start(0,src.loopStart);
  eng={master:master,lp:lp,src:src};
 }
 function engineSync(){
  if(!eng)return;
  var t=actx.currentTime,k=Math.max(0,Math.min(1,(rpm-900)/7050));
  eng.src.playbackRate.setTargetAtTime(0.55*Math.pow(1.25/0.55,k),t,.04);
  eng.lp.frequency.setTargetAtTime(700+rpm*.75*(holding?1:.55),t,.05);
  var vol=(holding||rpm>1100)?(reduced?.22:.42)*(.35+.65*k):0;
  eng.master.gain.setTargetAtTime(vol,t,vol>0?.05:.16);
 }
 if('IntersectionObserver' in window){
  new IntersectionObserver(function(es){if(es[0].isIntersecting)engineLoad();}).observe(btn);
 }else engineLoad();
 function draw(){
  var deg=-8+Math.max(0,Math.min(8000,rpm))/8000*188;
  needle.setAttribute('transform','rotate('+deg.toFixed(1)+' 100 112)');
  val.textContent=Math.round(rpm/10)*10;
  bars.forEach(function(b,i){var on=rpm/8000*14>i;
   b.style.height=on?(30+Math.random()*70)+'%':'14%';});
 }
 setInterval(function(){
  if(document.hidden){if(eng)eng.master.gain.setTargetAtTime(0,actx.currentTime,.05);return;}
  if(holding){
   rpm=Math.min(7950,rpm+(7950-rpm)*.055+38);
   if(rpm>7600)rpm=7600+Math.random()*350; // corte de giro: agulha e som quicam
  }else rpm=Math.max(900,rpm-(rpm-900)*.09-26);
  if(heroEl)heroEl.classList.toggle('revving',holding&&rpm>4200&&!reduced);
  if(holding&&rpm>5000&&!reduced)burst=3;
  draw();engineSync();
 },50);
 function on(e){e.preventDefault();holding=true;engineStart();
  btn.classList.add('revving');btn.setAttribute('aria-pressed','true');
  btn.textContent='SOLTA O PÉ!';}
 function off(){holding=false;btn.classList.remove('revving');
  btn.setAttribute('aria-pressed','false');btn.textContent='Segura e acelera';}
 btn.setAttribute('aria-pressed','false');
 btn.addEventListener('pointerdown',on);
 ['pointerup','pointerleave','pointercancel','blur'].forEach(function(ev){btn.addEventListener(ev,off);});
 btn.addEventListener('keydown',function(e){if((e.key===' '||e.key==='Enter')&&!e.repeat)on(e);});
 btn.addEventListener('keyup',off);
 draw();
}
// Scroll horizontal de serviços: arrastar, setas e progresso
var track=document.getElementById('hs-track'),bar=document.getElementById('hs-bar');
if(track){
 function prog(){var max=track.scrollWidth-track.clientWidth;
  if(bar)bar.style.width=(max>0?8+92*track.scrollLeft/max:100)+'%';}
 track.addEventListener('scroll',prog,{passive:true});prog();
 document.querySelectorAll('.hs-arrow').forEach(function(a){
  a.addEventListener('click',function(){track.scrollBy({left:parseInt(a.dataset.dir,10)*440,behavior:reduced?'auto':'smooth'});});});
 var down=false,sx=0,sl=0,moved=false;
 track.addEventListener('pointerdown',function(e){down=true;moved=false;sx=e.clientX;sl=track.scrollLeft;track.classList.add('dragging');});
 addEventListener('pointermove',function(e){if(!down)return;var dx=e.clientX-sx;
  if(Math.abs(dx)>6)moved=true;track.scrollLeft=sl-dx;});
 addEventListener('pointerup',function(){down=false;track.classList.remove('dragging');});
 track.addEventListener('click',function(e){if(moved){e.preventDefault();moved=false;}},true);
}
})();
// Garante estado final do título mesmo se animação CSS travar
setTimeout(function(){var t=document.querySelector('.mega-title');if(t)t.classList.add('title-in');},1700);

// Garagem viva + simulador + cliente ao vivo (polling, sem recarregar)
(function(){
"use strict";
function fmtKm(n){return Number(n).toLocaleString('pt-BR')+' km';}
// sliders de km
[['km','km-out','km-num'],['home-km','home-km-out',null]].forEach(function(cfg){
 var r=document.getElementById(cfg[0]),out=document.getElementById(cfg[1]),num=cfg[2]?document.getElementById(cfg[2]):null;
 if(!r)return;
 function sync(fromNum){if(fromNum&&num)r.value=num.value;if(out)out.textContent=fmtKm(r.value);if(num&&!fromNum)num.value=r.value;}
 r.addEventListener('input',function(){sync(false);});
 if(num)num.addEventListener('input',function(){sync(true);});
 sync(false);
});
// sintomas por zona no simulador
var simForm=document.getElementById('sim-form');
if(simForm){
 simForm.querySelectorAll('input[name=zone]').forEach(function(radio){
  radio.addEventListener('change',function(){
   simForm.querySelectorAll('.sym-zone').forEach(function(z){z.hidden=z.dataset.zone!==radio.value;});
  });
 });
}
// garagem viva: polling 15s, renderiza elevadores sem recarregar
var baysEl=document.getElementById('bays');
if(baysEl){
 var compact=baysEl.classList.contains('compact');
 function esc(s){var d=document.createElement('div');d.textContent=s==null?'':String(s);return d.innerHTML;}
 function render(board){
  var clock=document.getElementById('garage-clock');if(clock)clock.textContent=board.generated_at;
  var total=document.getElementById('garage-total');if(total)total.textContent=board.total;
  document.querySelectorAll('[data-stage]').forEach(function(el){el.textContent=board.counts[el.dataset.stage]||0;});
  var list=compact?board.bays.slice(0,4):board.bays;
  baysEl.innerHTML=list.map(function(b){
   return '<article class="bay"><img src="'+esc(b.photo)+'" alt="" loading="lazy" decoding="async"><div class="bay-shade"></div>'+
   '<div class="bay-in"><p class="bay-top"><span>'+esc(b.bay)+'</span><span class="badge fire">'+esc(b.stage_label)+'</span></p>'+
   '<h3>'+esc(b.vehicle)+'</h3><p class="bay-meta">Placa '+esc(b.plate)+' · '+esc(b.service)+'<br>Mecânico: <b>'+esc(b.mechanic)+'</b> · '+b.events+' atualizações com foto</p>'+
   '<div class="progress"><i style="width:'+b.progress+'%"></i></div><p class="bay-pct">'+b.progress+'% do caminho até a entrega</p></div></article>';
  }).join('')||'<div class="panel"><h3>Elevadores livres</h3><p style="color:var(--mut)">Nenhum veículo agora.</p></div>';
 }
 function poll(){if(document.hidden)return;fetch('/api/garagem',{headers:{'Accept':'application/json'}})
  .then(function(r){if(!r.ok)throw new Error();return r.json();}).then(render).catch(function(){});}
 setInterval(poll,15000);
}
// área do cliente: etapa/eventos ao vivo; recarrega só se chegou atualização nova
var liveStage=document.getElementById('live-stage');
if(liveStage){
 var known=null;
 function pollClient(){if(document.hidden)return;fetch('/api/acompanhar/status',{headers:{'Accept':'application/json'}})
  .then(function(r){if(!r.ok)throw new Error();return r.json();})
  .then(function(d){
   liveStage.textContent=d.stage_label;
   var ev=document.getElementById('live-events');if(ev)ev.textContent=d.events_count+' atualizações';
   if(known!==null&&(d.events_count!==known.count||d.stage!==known.stage))location.reload();
   known={count:d.events_count,stage:d.stage};
  }).catch(function(){});}
 pollClient();setInterval(pollClient,15000);
}

// takes da oficina: poster primeiro; vídeo só carrega ao entrar na tela,
// pausa fora dela; reduced-motion/economia de dados = só no toque.
var takeVideos=document.querySelectorAll('.take-video');
if(takeVideos.length){
 var noAuto=window.matchMedia('(prefers-reduced-motion: reduce)').matches||(navigator.connection&&navigator.connection.saveData);
 function loadTake(v){if(!v.src&&v.dataset.src){v.src=v.dataset.src;}}
 function playTake(v){loadTake(v);var p=v.play();if(p&&p.catch)p.catch(function(){});}
 takeVideos.forEach(function(v){
  var fig=v.closest('.take'),btn=fig?fig.querySelector('.take-play'):null;
  v.addEventListener('playing',function(){if(fig)fig.classList.add('playing');if(btn)btn.querySelector('span').textContent='❚❚';});
  v.addEventListener('pause',function(){if(fig)fig.classList.remove('playing');if(btn)btn.querySelector('span').textContent='▶';});
  function toggle(){if(v.paused)playTake(v);else v.pause();}
  v.addEventListener('click',toggle);
  if(btn)btn.addEventListener('click',toggle);
 });
 if('IntersectionObserver' in window&&!noAuto){
  var takeIO=new IntersectionObserver(function(entries){
   entries.forEach(function(en){
    if(en.isIntersecting&&en.intersectionRatio>=0.45)playTake(en.target);
    else if(!en.target.paused)en.target.pause();
   });
  },{threshold:[0,0.45,0.8]});
  takeVideos.forEach(function(v){takeIO.observe(v);});
 }
}
})();

/* ===== Extras: comparador, quiz sonoro, teia arrastável, assinatura ===== */
document.querySelectorAll('.compare-box').forEach(box=>{
  const range=box.querySelector('input[type=range]'), before=box.querySelector('.cmp-before'), img=before.querySelector('img');
  const sync=()=>{ before.style.width=range.value+'%'; img.style.width=box.clientWidth+'px'; };
  range.addEventListener('input',sync); addEventListener('resize',sync); sync();
});
document.querySelectorAll('[data-noise]').forEach(btn=>btn.addEventListener('click',()=>{
  const ctx=new (window.AudioContext||window.webkitAudioContext)(); const t=ctx.currentTime;
  const kind=btn.dataset.noise;
  if(kind==='chiado'||kind==='assobio'){ const o=ctx.createOscillator(),g=ctx.createGain();
    o.type='sine'; o.frequency.setValueAtTime(kind==='chiado'?5200:900,t);
    o.frequency.exponentialRampToValueAtTime(kind==='chiado'?6800:2400,t+1.1);
    g.gain.setValueAtTime(.0001,t); g.gain.exponentialRampToValueAtTime(.12,t+.1); g.gain.exponentialRampToValueAtTime(.0001,t+1.2);
    o.connect(g).connect(ctx.destination); o.start(t); o.stop(t+1.25); }
  else { const n=kind==='ronco'?26:5, gap=kind==='ronco'?.07:.28;
    for(let i=0;i<n;i++){ const o=ctx.createOscillator(),g=ctx.createGain();
      o.type=kind==='estalo'?'square':'sine'; o.frequency.value=kind==='batida'?90:kind==='estalo'?1400:110;
      const at=t+i*gap; g.gain.setValueAtTime(.22,at); g.gain.exponentialRampToValueAtTime(.0001,at+.12);
      o.connect(g).connect(ctx.destination); o.start(at); o.stop(at+.14); } }
}));
(function(){ const board=document.getElementById('teia-board'); if(!board) return;
  const svg=board.querySelector('.teia-lines'), blocks=[...board.querySelectorAll('.teia-block')];
  const lines=()=>{ const w=board.scrollWidth,h=board.scrollHeight;
    svg.setAttribute('viewBox',`0 0 ${w} ${h}`); svg.style.width=w+'px'; svg.style.height=h+'px';
    let html=''; for(let i=0;i<blocks.length-1;i++){ const a=blocks[i],b=blocks[i+1];
      html+=`<line x1="${a.offsetLeft+120}" y1="${a.offsetTop+40}" x2="${b.offsetLeft+120}" y2="${b.offsetTop+40}" stroke="rgba(255,122,26,.55)" stroke-width="2" stroke-dasharray="6 5"/>`; }
    svg.innerHTML=html; };
  // Posição do ponteiro em coordenadas do board: viewport -> board (rect) + rolagem interna.
  const boardPos=e=>{ const r=board.getBoundingClientRect();
    return {x:e.clientX-r.left+board.scrollLeft, y:e.clientY-r.top+board.scrollTop}; };
  blocks.forEach(block=>{ const head=block.querySelector('header');
    const xInput=block.querySelector('[name=x]'), yInput=block.querySelector('[name=y]');
    let drag=null;
    const sync=()=>{ xInput.value=Math.round(block.offsetLeft); yInput.value=Math.round(block.offsetTop); };
    head.addEventListener('pointerdown',e=>{ const p=boardPos(e);
      drag={dx:p.x-block.offsetLeft, dy:p.y-block.offsetTop};
      head.setPointerCapture(e.pointerId); block.style.zIndex=5; });
    head.addEventListener('pointermove',e=>{ if(!drag) return; const p=boardPos(e);
      block.style.left=Math.max(0,Math.round(p.x-drag.dx))+'px';
      block.style.top=Math.max(0,Math.round(p.y-drag.dy))+'px';
      sync(); lines(); });
    const end=()=>{ if(drag){sync(); lines();} drag=null; block.style.zIndex=''; };
    head.addEventListener('pointerup',end);
    head.addEventListener('pointercancel',end); });
  lines();
})();
(function(){ const pad=document.getElementById('sign-pad'); if(!pad) return;
  const ctx=pad.getContext('2d'); ctx.lineWidth=3; ctx.lineCap='round'; ctx.strokeStyle='#14100c';
  let drawing=false,last=null;
  const pos=e=>{ const r=pad.getBoundingClientRect(); return {x:(e.clientX-r.left)*pad.width/r.width,y:(e.clientY-r.top)*pad.height/r.height}; };
  pad.addEventListener('pointerdown',e=>{ drawing=true; last=pos(e); pad.setPointerCapture(e.pointerId); });
  pad.addEventListener('pointermove',e=>{ if(!drawing) return; const p=pos(e);
    ctx.beginPath(); ctx.moveTo(last.x,last.y); ctx.lineTo(p.x,p.y); ctx.stroke(); last=p; });
  pad.addEventListener('pointerup',()=>drawing=false);
  document.getElementById('sign-clear').addEventListener('click',()=>ctx.clearRect(0,0,pad.width,pad.height));
  document.getElementById('sign-form').addEventListener('submit',()=>{
    document.getElementById('sign-data').value=pad.toDataURL('image/png'); });
})();
