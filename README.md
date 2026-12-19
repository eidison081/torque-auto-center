# Torque Auto Center

Sistema PHP 8.2+ (MVC próprio, PDO, SQLite) de oficina para carro e moto.
Demonstração fictícia para avaliação técnica: dados, pessoas, endereço, CNPJ,
redes e WhatsApp são demonstrativos. A pedido do dono não há banner visual
de demonstração na home; o caráter demonstrativo está documentado aqui, no
rodapé ("painel sem senha, para o professor") e nos textos das páginas.

Site publicado: https://torque-auto-center.ct.ws/
Repositório: https://github.com/eidison081/torque-auto-center

## O que o sistema faz

- **Agendamento real**: serviço por zona, mecânico compatível validado no
  servidor, duração sempre do banco, expediente/almoço/domingo fechado,
  sem sobreposição, criação atômica (`BEGIN IMMEDIATE`). O mecânico do
  horário escolhido é o registrado (`mechanic_id`).
- **Agendamento → ordem**: cliente consulta pelo código `AG-…` + telefone;
  a oficina recebe o veículo no painel e converte em ordem de serviço uma
  única vez (transação + índice único). Agendamento não recebido não
  aparece na garagem viva.
- **Garagem viva**: elevadores com etapa, mecânico, progresso e fila com
  espera estimada por mecânico.
- **Área do cliente**: código da ordem ou do agendamento + telefone, demo
  em um clique (`TORQUE-DEMO2026`), eventos com foto, orçamento e itens,
  sinal/saldo, dois aceites distintos e registrados com valor exato:
  aprovação eletrônica por clique e aceite com assinatura desenhada
  validada (PNG real, dimensões e tinta; sem alegar certificação digital).
  Alterar o orçamento ou aplicar benefícios depois do aceite invalida a
  aprovação anterior e exige novo aceite do novo valor,
  benefícios aplicados (indicação 15%, crédito do clube, desconto fora
  de pico), checklist de 50 itens por zona, garantia emitida na entrega,
  avaliação após entrega, lembrete por km, PDF paginado e `.ics` com a
  data/horário verdadeiros do agendamento.
- **Histórico por QR**: token aleatório de 128 bits, só o hash é legível
  no banco (texto puro cifrado com AES-256-GCM e chave do ambiente),
  revogável e renovável, QR gerado localmente em PHP puro
  (`src/Services/QrCode.php`, byte mode, ECC M, versões 1–6), sem serviço
  externo e sem revelar telefone/placa completa.
- **Simulador de revisão** por km/idade/uso/sintomas, com peça conferida
  no estoque, tempo, faixa estimada e horário real.
- **Diagnóstico por sintomas** respeitando a zona (moto não cai em serviço
  de carro e vice-versa) e **quiz do barulho** com respostas obrigatórias.
- **Clube Torque**: pontos por real pago, resgate real de crédito com
  ledger auditável, indicação anti-autoindicação/anti-reuso com desconto
  efetivamente aplicado ao orçamento.
- **Preço dinâmico** transparente, nunca acima da tabela, aplicável ao
  orçamento pelos benefícios.
- **Frota**: atualização de km, registro de manutenção e recálculo da
  próxima revisão, alertas vencendo/vencido.
- **Mercado**: compramos seu veículo, peças de injeção e carburado com
  reserva/baixa atômica, troca da peça velha com desconto, transições de
  status validadas (sem devolução dupla de estoque).
- **Painel**: dashboard, ordens (etapas com transições válidas, orçamento
  + itens, pagamento idempotente, estorno), agenda com conversão,
  veículos, mecânicos, estoque com histórico, caixa (contratado, recebido
  líquido, pendente, despesas, estornos e estorno devido de canceladas),
  mensagens, inteligência (ranking, previsão, mapa de calor, fila,
  estoque preditivo, alertas de km) e mercado.
- **Assistente demonstrativo local** alimentado pela Teia de fluxo
  (`flow_blocks`): editar o bloco muda a resposta; variáveis
  `{nome}`/`{servico}` só com dados reais da sessão do cliente.
- Vídeos IA ilustrativos sinalizados, lazy loading, posters WebP.

## Dinheiro

Tudo em centavos inteiros. Entrada brasileira centralizada em
`parse_brl()`: `1500`, `1500,00`, `1.500,00`, `1.500,50` e `1,50`
funcionam; negativo, ambíguo e fora do limite são recusados. Pagamento
acima do saldo, em ordem cancelada ou sem orçamento é recusado; estorno
não passa do recebido líquido; orçamento não desce abaixo do pago líquido
e os itens discriminados somam o orçamento.

## Modo demonstração × produção

- **Demonstração** (padrão desta entrega): `TORQUE_DEMO_MODE=1` — painel
  aberto para o professor, banco exclusivo `database/torque-demo.sqlite`
  só com dados fictícios e chave exclusiva de demonstração. Na primeira
  abertura, se existir o banco legado `database/torque.sqlite` (versões
  anteriores), ele é copiado para o banco demo preservando os dados e o
  arquivo original.
- **Produção**: defina no ambiente do servidor:

  ```bash
  TORQUE_DEMO_MODE=0
  TORQUE_ADMIN_USER=admin
  TORQUE_ADMIN_PASSWORD_HASH=<saída de password_hash('sua-senha', PASSWORD_DEFAULT)>
  TORQUE_APP_KEY=<chave própria, aleatória, mínimo 32 caracteres>
  TORQUE_PRODUCTION_DB=/caminho/fora-da-raiz-publica/torque-producao.sqlite
  TORQUE_BASE_URL=https://seu-dominio
  ```

  Sem `TORQUE_APP_KEY` válida (ou com a chave de demonstração) a aplicação
  recusa iniciar em produção. Sem caminho explícito de banco
  (`TORQUE_PRODUCTION_DB` ou `TORQUE_DB`) também recusa: produção nunca
  usa o banco demo por acidente, o caminho não pode ser o arquivo demo nem
  ficar dentro de `public/`, e nenhum cliente/veículo/ordem/pagamento
  fictício é semeado (só schema e migrações). `TORQUE_DB` continua sendo a
  sobrescrita explícita usada pelos testes e por ambientes configurados.
  QRs antigos da demonstração, cifrados com a chave demo anterior,
  continuam legíveis só no modo demo; em produção só a chave do ambiente
  cifra/decifra o token de histórico.

  Todas as rotas `/painel/*` (GET e POST) passam a exigir login em
  `/painel/login`, com `password_verify`, regeneração de sessão, rate
  limit de tentativas e logout. Também é possível cadastrar usuários na
  tabela `admin_users` (sempre com `password_hash`). Nenhuma senha fica
  hardcoded.

## Segurança

CSRF em todo POST, verificação de origem host+porta, CSP com nonce para o
JS inline, cookies `HttpOnly`/`SameSite=Lax`/`Secure` em HTTPS,
`session.use_strict_mode`, rate limit global por IP e por identificação do
cliente (trocar o código não contorna), upload de foto validado por
conteúdo/dimensões/tamanho com nome aleatório e pasta sem execução de PHP,
`.htaccess` bloqueando `database/`, `src/`, `views/`, `tests/` e arquivos
internos, mensagens de erro sem detalhes internos.

## Banco e migrações

SQLite via PDO, bancos separados por modo (demo:
`database/torque-demo.sqlite`; produção: caminho explícito fora da raiz
pública; nenhum dos dois vai no ZIP de deploy, para preservar o banco ao
vivo). Migrações versionadas e idempotentes em `src/Core/Db.php`
(`seed_version`, `market_version`, `extras_version`, `audit_version=5` e
`final_version=6`), transacionais, preservando registros existentes:
tokens de histórico, estornos, resgates do clube, ledger de benefícios,
índice único anti-dupla ordem por agendamento, idempotência de pagamento
e histórico de aceites do orçamento (`budget_approvals`: método
clique/assinatura desenhada, valor exato, hash do IP, status
válida/invalidada). Na agenda, agendamento confirmado só pode ser
cancelado ou recebido convertendo em ordem de serviço — não há ação
"Concluir" na agenda; andamento e conclusão pertencem à ordem.

## Rodar local

```bash
php -S 127.0.0.1:8099 -t public public/index.php
# abre http://127.0.0.1:8099/
```

Requisitos: PHP 8.2+ com `pdo_sqlite`, `json`, `fileinfo`, `mbstring`,
`openssl`, `zlib`. Sem GD/Imagick: assinatura e QR são validados/gerados
em PHP puro.

## Testes

```bash
php tests/run.php   # banco temporário, não toca nos dados demonstrativos
```

153 testes de comportamento (contagem real da execução, não estimativa):
agendamento/concorrência/conversão, moeda, financeiro/estorno/
idempotência, benefícios, QR (token, rotação, revogação, SVG local),
assinatura (válida/vazia/corrompida), diagnóstico por zona, quiz, clube,
frota, checklist, estoque/transições, mercado, migrações, separação dos
bancos demo/produção, produção sem chave recusada, produção sem dados
fictícios, agenda sem "Concluir", Teia protegida fora da demo,
estornos separados por status da ordem (cancelada não abate o
recebido), pontos do clube sobre o líquido de estorno excluindo
ordens canceladas, QR revogado não reemitido por leitura, garantia sem
prorrogação em reemissão, idempotência divergente recusada, benefício
zero sem queimar a aplicação única, km de frota sem retroceder e
invalidação de aceites (clique e
assinatura) ao alterar orçamento/aplicar benefícios. Em produção,
`TORQUE_DB` e `TORQUE_PRODUCTION_DB` passam pelas mesmas validações:
demo, legado e `public/` são recusados também via `..` e symlink
(inclusive symlink pendurado), configurações divergentes entre as duas
variáveis são recusadas como ambíguas e caminho temporário externo
válido continua aceito para a suíte. A suíte usa banco temporário via
`TORQUE_DB` e não toca nos bancos demo/produção. Verificação em
Chromium headless (CDP): 55/55 — 10 rotas × 360/390/430/768/1440px
sem rolagem horizontal da página, links do avaliador na home e sem
banner de demonstração.

## Estrutura

```
config.php            configuração e modos demo/produção (ambiente)
public/index.php      rotas, sessão, CSP, rate limit, guarda do painel
public/assets/        CSS, JS (inline com nonce), imagens, vídeos
src/Core/             Db (migrações/seeds) e Helpers (moeda, CSRF, rate limit)
src/Controllers/      Site, Client, Admin
src/Services/         Booking, Finance, Garage, Revision, Extras, Market, QrCode
views/                site, client, admin, layout
tests/run.php         suíte automatizada
```

## Limitações conhecidas

- Lembrete por km gera alerta no painel; não há envio externo (WhatsApp/
  e-mail) sem credenciais configuradas — a interface não afirma envio.
- Sons do quiz são sintetizados no navegador, não gravações reais.
- Faixas do simulador e de "compramos seu veículo" são estimativas
  demonstrativas; orçamento fechado nasce do diagnóstico aprovado.
- Fotos dos elevadores são da oficina por zona; a foto real de cada
  veículo entra pelo upload do mecânico na ordem/checklist.
- Assistente é determinístico e local, não IA externa nem atendente humano.

## Roteiro rápido para o professor

1. Home → conta-giros e vídeos da oficina.
2. `/simulador`: moto, 28.400 km, uso pesado → plano com estoque e horário.
3. `/agendar`: escolhe horário (mecânico aparece) e guarda o código `AG-…`.
4. `/acompanhar`: entra com o código do agendamento; depois demo em um
   clique para ver ordem, QR, checklist, benefícios e assinatura.
5. `/painel/agenda`: recebe o veículo (converte em ordem).
6. `/painel/ordens`: orçamento com itens, pagamento, estorno, checklist
   com foto, etapas até entregar (garantia nasce aí).
7. `/teia`: edita a mensagem do Clube e testa o assistente.
8. `/diagnostico`, `/clube`, `/frota`, `/pecas`, `/compramos-seu-veiculo`.
