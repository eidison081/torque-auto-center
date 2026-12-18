# Torque Auto Center

Sistema completo de oficina para **carro e moto** — demonstração fictícia para avaliação técnica.
PHP 8.2+ (MVC próprio, sem framework), PDO + SQLite, pt-BR, mobile-first.

Identidade: grafite quase preto, ferro e laranja de brasa. **CAR ZONE** e **MOTO ZONE**
separadas, com equipe, elevador e serviços próprios para cada máquina.

## Como rodar

```bash
php -S 127.0.0.1:8097 -t public public/index.php
# abre http://127.0.0.1:8097
```

O banco SQLite é criado e populado automaticamente na primeira requisição
(`database/torque.sqlite`, seed versionado em `meta.seed_version`, roda uma única vez).
Para usar outro banco: `TORQUE_DB=/caminho/banco.sqlite php -S ...`

Na hospedagem compartilhada (Apache): aponte o domínio para a raiz do projeto;
o `.htaccess` da raiz reescreve `/assets/*` para `public/assets/*` e o restante
para `public/index.php`, bloqueando `database/`, `src/`, `views/`, `tests/` e `*.sqlite`.
O JavaScript vai **inline** no layout (lição da Barbearia Dominus: a hospedagem pode
bloquear `.js` direto com 403); o arquivo-fonte continua em `public/assets/js/app.js`.

## O que tem

- **Site**: home imersiva full-bleed ("Ferro. Fogo. Motor." em tipografia gigante
  sobre a foto, TORQUE vazado, marquee inclinado, split diagonal interativo
  CAR ZONE × MOTO ZONE que expande no hover, números grandes com contagem,
  storytelling 01–04 e equipe full-bleed) — identidade própria, fora do padrão
  texto+foto dos outros sistemas. 12 serviços (6 de carro, 6 de moto), contato
  que **persiste** a mensagem.
  **Sem preço público** — orçamento só dentro da ordem, depois do diagnóstico.
- **Agendamento** (`/agendar`): zona → serviço → mecânico → data → horários livres
  reais via `/api/horarios`. Duração sempre do banco (nunca do navegador),
  mecânico precisa ser compatível com a especialidade, respeita expediente,
  almoço, dias de trabalho (seg–sáb) e sobreposição. Criação atômica
  (`BEGIN IMMEDIATE` + revalidação dentro da transação).
- **Área do cliente** (`/acompanhar`): sem senha — código da ordem + telefone,
  ou demonstração em um clique (`TORQUE-DEMO2026`). Etapa do veículo em linha
  do tempo (recebido → diagnóstico → aguardando peça → em serviço → pronto →
  entregue), diagnóstico, itens do orçamento, sinal pago, saldo, aprovação do
  orçamento, lembrete `.ics` e WhatsApp demonstrativo.
- **Painel da oficina** (`/painel`, sem senha para o professor): dashboard com
  KPIs, gráfico de recebidos por mês e próximos agendamentos; ordens de serviço
  (mudar etapa, orçamento, receber pagamento sem passar do saldo); agenda;
  veículos/clientes (telefone mascarado); mecânicos e especialidades; estoque
  de peças com **alerta de estoque baixo** e ajuste com histórico; fluxo de caixa
  (contratado ≠ recebido ≠ pendente; despesas); mensagens do site.
- **Assistente demonstrativo** local (regras, não é IA externa nem atendente
  humano) e WhatsApp demonstrativo com número fictício, rotulados como tal.

## Segurança da demonstração

Demo aberta é intencional: painel e área do cliente sem senha para avaliação.
Mesmo assim: CSRF em todo POST, verificação de origem com host+porta,
headers de segurança (CSP, nosniff, frame), escape de saída (XSS), telefones
mascarados no painel, rate limit persistente no contato e nas tentativas da
área do cliente (identificadores em hash), honeypot anti-spam, pagamento nunca
acima do saldo, estoque nunca negativo. Todos os dados são fictícios.

## Testes

```bash
php tests/run.php
```

21 testes de comportamento em banco temporário: zonas/serviços, mecânico
incompatível, duração adulterada pelo POST ignorada, sobreposição, almoço,
domingo/data inválida/passada, slots só de mecânicos compatíveis, saldo
(orçamento − sinal), pagamento acima do saldo, caixa coerente, contato
persistido, seed idempotente e **concorrência real** (2 processos disputando a
mesma vaga — só um vence).

## Estrutura

```
config.php            configurações da demo
public/index.php      roteador + segurança (origem/CSRF/headers)
public/assets/        CSS, JS (fonte; servido inline) e imagens otimizadas
src/Core/             Db (schema+seed versionado) e helpers
src/Services/         BookingService (agenda) e FinanceService (caixa)
src/Controllers/      Site, Client (área do cliente) e Admin (painel)
views/                site/, client/, admin/ e layout.php
tests/run.php         testes de comportamento
database/             SQLite criado na primeira execução (não versionado)
```

## Home CINEMA (18/12/2026, nível superior)
Preloader "girando a chave", hero cinematográfico com parallax em camadas
(mouse + scroll), faíscas em canvas, grão de filme, tipografia experimental
com máscara por linha, conta-giros RPM interativo (segurar acelera até a
faixa vermelha, com barras de "som visual", tremida do título e burst de
faíscas), cursor em anel + hover magnético (só mouse), split diagonal
CAR × MOTO com selo giratório, serviços em scroll horizontal arrastável
(12 cards do banco, setas + barra de progresso, link direto pro agendamento
do serviço), equipe em pôster numerado e CTA gigante. Tudo respeita
`prefers-reduced-motion`; sem JS a home continua legível e o preloader
some sozinho por CSS. Regras/painel/cliente/agendamento intactos —
`php tests/run.php` 21/21.


## Garagem viva + Simulador de revisão (sistema que faz — 18/12)

A Torque deixou de ser vitrine: o núcleo agora é operação.

- **`/simulador`** — km, idade, uso (cidade/estrada/pesado) e sintomas viram plano
  item a item (agora × próxima), com o porquê de cada item, peça conferida no
  estoque real (`em estoque`/`encomendar`), tempo de bancada somado, faixa
  estimada demonstrativa, saúde estimada e horários livres reais da agenda.
  A simulação persiste com código `SIM-XXXXXX` e vai anexada ao agendamento.
- **`/garagem`** — quadro ao vivo dos elevadores (ordens abertas do banco):
  etapa, mecânico, progresso e contagem por etapa, placa mascarada, polling
  de 15s em `/api/garagem` sem recarregar.
- **Área do cliente ao vivo** — feed "Da bancada pra ti" com foto do mecânico,
  polling em `/api/acompanhar/status`; aprovação do orçamento gera evento.
- **Painel** — mecânico publica atualização com foto (upload validado JPG/PNG/
  WebP até 4 MB ou foto demo) em Ordens; mudar etapa também gera evento.
- Tabelas novas: `order_events`, `simulations` (seed v2 idempotente).
- Testes: `php tests/run.php` — 40/40 (simulador, estoque, sintoma, uso pesado,
  garagem sem vazar placa/telefone, eventos).

## Takes da oficina (vídeo)
Seção de takes curtos em vídeo IA real (10s, loop, 960×540, sem áudio, ~0,5–1 MB cada) na home (6), garagem (4) e simulador (3): oficina por inteiro com a galera trabalhando, moto consertando, moto pronta/entrega, carro desmontado, diagnóstico e teste, e pintura na cabine. Poster WebP primeiro, vídeo só carrega ao entrar na tela (`preload="none"` + `data-src` + IntersectionObserver), pausa fora da tela, toque alterna play/pause, e com `prefers-reduced-motion`/economia de dados só toca no toque. Arquivos em `public/assets/video/*.mp4` e posters em `public/assets/img/posters/`. Imagens ilustrativas geradas por IA, sinalizado na tela.


## Tudo, sem modo TV (18/12/2026)

- `/diagnostico` — diagnóstico guiado por sintomas (causas ranqueadas, urgência,
  serviço certo, persiste com código DIA-XXXXXX) + **quiz “que barulho é esse”**
  com sons sintetizados no navegador (WebAudio).
- `/antes-depois` — comparador arrastável antes/depois (imagens IA ilustrativas).
- `/clube` — Clube Torque (1 pt/R$1, crédito teto R$45 só do banco), indicação
  com anti-reuso/anti-autoindicação e **preço dinâmico transparente** (desconto
  fora de pico, nunca acima da tabela).
- `/frota` — manutenção de frota de empresas com alerta por km/data.
- `/teia` — teia de fluxo editável e arrastável; o assistente obedece, persiste.
- Área do cliente: **QR do histórico** (`/historico/{token}`, placa mascarada),
  **garantia digital**, **checklist de 50 itens com foto**, **assinatura digital**
  de aprovação (canvas), avaliação do mecânico, lembrete por km, fila de
  elevadores com espera estimada e **histórico em PDF** gerado sem biblioteca.
- `/painel/inteligencia` — ranking de mecânicos, previsão de movimento (7 dias),
  mapa de calor da agenda, fila de elevadores e estoque preditivo (cobertura em
  dias + sugestão de compra).
- Sem modo TV, como pedido. Testes: `php tests/run.php` — 65/65.

## Mercado Torque (18/12/2026)

- `/compramos-seu-veiculo` — **compramos seu veículo** (carro e moto): ano, km e
  estado geram faixa estimada demonstrativa na hora; a oferta persiste com código
  `COMPRA-XXXXXX` e aparece em `/painel/mercado` para avaliação/proposta.
- `/pecas` — balcão de **peças de injeção e carburado** (carro/moto), filtro por
  sistema/zona/busca, estoque real e **reserva com baixa atômica no estoque**
  (cancelar no painel devolve). Preços demonstrativos.
- **Deixe a peça velha e ganhe desconto na nova** (troca da base, em `/pecas#troca`):
  reutilizável −25%, recuperável −18%, sucata −8%, crédito até R$ 450, código
  `TROCA-XXXXXX`, conferência na bancada antes de fechar.
- `/onde-estamos` — mapa ilustrativo, endereço demonstrativo (Av. das Oficinas,
  1000, Cabo de Santo Agostinho/PE), horários e **redes sociais** demonstrativas
  (@torqueautocenter.demo).
- Rodapé: endereço, redes sociais e **CNPJ fictício 00.000.000/0001-00**
  (demonstrativo, sem validade fiscal).
- `/painel/mercado` — ofertas de compra, reservas e trocas com status editável
  (telefones mascarados). Tabelas: `vehicle_offers`, `part_requests`,
  `part_tradeins`; catálogo seed `market_version=4` idempotente.
- Testes: `php tests/run.php` — 75/75.
