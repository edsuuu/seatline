# seatline: arquitetura

Leia antes `docs/objetivo.md`. Os números entre parênteses (critério N) apontam para lá.

## Stack

Versões conferidas nos registros oficiais em 23/12/2026 (Packagist e npm). Todas travadas, com `composer.lock` e `package-lock.json` versionados.

| Peça | Versão | Uso |
|---|---|---|
| PHP | 8.4 | o Pest 5 exige 8.4 |
| Laravel | 13.49.0 | aplicação |
| Livewire | 4.4.13 | telas; componentes de classe (`make_command.type = class`), `csp_safe` ligado |
| bacon/bacon-qr-code | 3.1.1 (BSD-2) | QR do link da fila em SVG |
| Tailwind | 4.3.5, com `@tailwindcss/vite` 4.3.5 | tokens em `@theme` |
| Vite e laravel-vite-plugin | 8.4.5 e 3.2.2 | build |
| Pest, Larastan, Pint | 5.5.0, 3.16.0, 1.33.0 | teste, análise, estilo |
| Playwright | 1.66.1, com o Chrome já instalado (`channel: 'chrome'`) | teste de navegador, prints e vídeo |
| embedded-postgres | 18.7.0-beta.19 (PostgreSQL 18.7), só em `tools/pg/` | prova local em PostgreSQL |
| Bodoni Moda | `@fontsource-variable/bodoni-moda` 5.3.1 (OFL-1.1) | fonte de título; o WOFF2 e a licença são copiados para `public/fonts/` |
| Lucide | `lucide-static`, versão travada pela T2 (ISC) | ícones; só os SVG usados são copiados para componentes Blade |

Banco: SQLite 3.54 no desenvolvimento; PostgreSQL 18 e MySQL 8.4 em produção. Sem Fortify, sem Reverb, sem fila do Laravel, sem biblioteca de mapa ou de gráfico.

## Módulos

```
app/
  Domain/                  PHP puro. Não importa Illuminate, não lê relógio, banco nem config.
    SlotClock.php            instante UTC <-> quarto de hora; janela real de um turno no fuso da casa; rótulo local
    Availability.php         horários livres, dados mesas, junções, quartos ocupados, bloqueios e regras
    SeatingPlan.php          ordem das candidatas para um grupo (mesa única antes de junção, menor sobra)
    WaitEstimator.php        faixa de espera por sorteio; ritmo da noite
    ReservationStatus.php    enum com as transições permitidas
    WaitlistStatus.php       enum com as transições permitidas
  Services/
    Booking/TableHoldService.php     único lugar que escreve em table_slots
    Booking/ReservationService.php   reservar, cancelar, sentar, liberar, mover, mudar tamanho, não comparecimento
    Waitlist/WaitlistService.php     entrar, chamar, sentar, sair, vencer chamada
    Waitlist/WaitQuoteService.php    monta a entrada do estimador, guarda a faixa mostrada, mede o acerto
    Floor/FloorService.php           mesas, junções e elementos do mapa
    Notices/NoticeService.php        caixa de saída e entrega
    Shift/ShiftBoardService.php      dados prontos da visão do turno para um instante
  Livewire/
    Booking/     Form, Show                      reserva pública e página da reserva
    Waitlist/    Join, Show                      entrada pela porta e página do cliente
    Staff/       Login, ShiftBoard, FloorMap, Timeline, WaitlistPanel, FloorEditor, Closures, Notices, Settings
  Console/       TickCommand, PruneCommand, WaitBenchmarkCommand, DemoCommand
  Http/Middleware/SecurityHeaders.php            CSP com nonce e cabeçalhos
  Models/        Venue, ServicePeriod, DiningTable, TableCombination, Reservation, WaitlistEntry, Closure, Notice, User
  Mail/          ReservationConfirmed, ReservationCancelled, WaitlistJoined, WaitlistCalled
routes/          web.php (público), painel.php (equipe), console.php (agenda)
tools/           pg/ (PostgreSQL local), midia/ (prints e vídeo), conferir-instalacao.sh, conferir-publicacao.sh
site/            página estática, sem build
```

A regra de dependência: `Livewire` e `Console` chamam `Services`; `Services` usam `Models` e `Domain`; `Domain` não conhece ninguém. Interface só entra com segunda implementação real; hoje não há nenhuma.

## Dados

Tempo é sempre inteiro. `slot` é o instante UTC em segundos dividido por 900 (quarto de hora). Não existe coluna de data e hora local.

| Tabela | Colunas que importam |
|---|---|
| `venues` (uma linha) | `name`, `phone`, `timezone` (IANA), `offer_interval_minutes` (15 ou 30), `min_notice_minutes`, `horizon_days`, `max_party_online`, `cancel_until_minutes`, `reservation_tolerance_minutes`, `call_tolerance_minutes`, `auto_no_show` (bool), `stay_minutes_small`, `_medium`, `_large`, `_xlarge` (1 a 2, 3 a 4, 5 a 6, 7 ou mais), `max_active_per_contact`, `retention_days`, `fixtures` (JSON: retângulos com rótulo, como balcão e entrada), `last_tick_at` |
| `service_periods` | `weekday` (0 a 6), `name`, `opens_at` e `closes_at` (minutos desde 00:00 no relógio local; fechamento menor ou igual à abertura quer dizer dia seguinte), `last_seating_minutes` |
| `dining_tables` | `label`, `min_seats`, `max_seats`, `shape` (round, square, rect), `x`, `y`, `width`, `height`, `rotation`, `is_active` |
| `table_combinations` e `combination_table` | `name`, `min_seats`, `max_seats`, `is_active`; pivô com as mesas |
| `reservations` | `token_hash` (único), `idempotency_key` (único, nulo), `source` (public, staff, waitlist), `guest_name`, `guest_email`, `guest_phone`, `contact_hash`, `party_size`, `start_slot`, `slot_count`, `business_date`, `service_period_id`, `status`, `table_label` (texto pronto, por exemplo "4+5"), `seated_at`, `left_at`, `cancelled_at`, `no_show_at`, `notes` |
| `table_slots` | `table_id`, `slot`, `reservation_id`; **chave primária (`table_id`, `slot`)**; índice em `reservation_id` |
| `waitlist_entries` | `token_hash` (único), `source` (door, staff), `guest_name`, `guest_email`, `guest_phone`, `party_size`, `business_date`, `status`, `joined_at`, `called_at`, `call_expires_at`, `seated_at`, `closed_at`, `reservation_id`, `quoted_low_minutes`, `quoted_high_minutes`, `quote_is_initial` |
| `closures` | `starts_on`, `ends_on` (datas do dia de serviço), `service_period_id` (nulo quer dizer o dia todo), `reason`, `created_by` |
| `notices` | `kind`, `recipient_email` (nulo quer dizer só link), `subject`, `body`, `link`, `status` (pending, sent, failed, link_only), `attempts`, `last_error`, `reservation_id`, `waitlist_entry_id`, `sent_at` |
| `users` | `name`, `email`, `password`, `role` (manager, host) |

Estados e transições (`CHECK` nos três bancos para o conjunto de valores; a transição é `UPDATE ... WHERE status = <anterior>` e vale pelas linhas afetadas):

- Reserva: `booked` → `seated` → `completed`; `booked` → `cancelled`; `booked` → `no_show`. Nada sai de `completed`, `cancelled` ou `no_show`.
- Fila: `waiting` → `called` → `seated`; `called` → `no_show`; `called` → `waiting` (a recepção desfaz a chamada); `waiting` ou `called` → `left` (o cliente saiu) ou `removed` (a recepção tirou).

Quartos antigos (`slot` de mais de 2 dias) são apagados pelo `seatline:prune`. O histórico fica em `reservations`.

## Fluxo de dados

### Reservar (público e recepção)

1. `Booking\Form` recebe data, pessoas e horário. Propriedade pública é fronteira de confiança: tudo é validado de novo na ação.
2. `ReservationService::book()` lê `Venue`, turnos, bloqueios, mesas, junções e os quartos ocupados do dia de serviço, e pede a `Availability` se aquele início é oferecido (turno, antecedência, horizonte, bloqueio, tamanho). Não é: recusa sem gravar (critério 7).
3. `SeatingPlan` devolve as candidatas em ordem.
4. Para cada candidata, uma transação: grava a reserva, grava o aviso em `notices` e chama `TableHoldService::hold()`, que insere um `table_slots` por mesa e por quarto, em ordem de (`table_id`, `slot`). Violação da chave única desfaz a transação e passa para a próxima candidata. Impasse (MySQL) repete a mesma candidata até 3 vezes.
5. Nenhuma candidata sobrou: `NoTableAvailable`. A tela diz que o horário acabou de lotar e recarrega os horários.
6. Depois do commit, `NoticeService::deliver()` tenta o e-mail. Falha fica registrada no aviso e o `tick` tenta de novo.

`idempotency_key` vem de um campo gerado na carga do formulário. Chave repetida devolve a reserva que já existe (critério 8).

### Sentar, liberar, mover, permanecer

- **Sentar**: `booked` → `seated`. Se chegou cedo, os quartos entre agora e o início são inseridos; se algum está ocupado, a tela avisa e nada muda.
- **Liberar**: `seated` → `completed`, grava `left_at` e apaga os quartos a partir do quarto atual. A mesa fica livre na hora.
- **Mover ou mudar tamanho**: numa transação, insere os quartos novos e apaga os antigos. Se os novos colidem, nada muda.
- **Permanecer**: a cada passada, o `tick` insere o próximo quarto de cada grupo sentado cujo tempo acabou. Se o quarto já é de outra reserva, não insere: a visão do turno mostra o conflito para a reserva seguinte e oferece mover (critério 33).

### Fila

1. `WaitlistService::join()` cria a entrada com segredo próprio. `WaitQuoteService` calcula a faixa de todos os grupos de uma vez e grava em `quoted_*` a faixa que este cliente viu ao entrar.
2. A página do cliente consulta a cada 10 s (`wire:poll.10s`). A posição é a contagem de entradas ativas mais antigas mais 1.
3. `WaitlistService::call(entry, candidata)` cria uma linha em `reservations` (`source = waitlist`, início no quarto atual) pelos mesmos passos 3 e 4 da reserva, marca a entrada como `called` e grava `call_expires_at`. Duas recepções na mesma mesa: uma recebe a violação da chave e a mensagem "a mesa acabou de ser ocupada" (critério 16).
4. Chegou: `seated` nas duas linhas. Não chegou até `call_expires_at`: o `tick` marca `no_show`, cancela a reserva de apoio e apaga os quartos.

### Estimativa de espera

`WaitQuoteService` monta a entrada e `WaitEstimator` (puro) devolve a faixa de cada grupo:

- **Permanências medidas**: `left_at - seated_at` das reservas concluídas nos últimos 60 dias, por tamanho de grupo (1 a 2, 3 a 4, 5 a 6, 7 ou mais). Com menos de 30 em um tamanho, usa a permanência configurada vezes um fator sorteado entre 0,7 e 1,3, e marca a faixa como inicial.
- **Mesa ocupada**: sorteia uma permanência entre as medidas que são maiores que o tempo que o grupo já está sentado. Se menos de 5 forem maiores, sorteia de 5 a 30 min. Nunca supõe que a mesa sai agora.
- **Reservas futuras**: a mesa só serve à fila se nenhuma reserva começa dentro da permanência configurada; senão, só depois dela.
- **Ritmo da noite**: fator `f` entre 0,7 e 1,4 que faz o número de grupos que já saíram hoje bater com o esperado pelo histórico esticado por `f`, puxado para 1 quando há poucos grupos (`n / (n + 10)`). Com menos de 6 grupos sentados no dia, `f = 1`.
- **Sorteio**: 200 rodadas. Em cada uma, a fila é atendida em ordem, cada grupo na unidade (mesa ou junção) que serve e libera primeiro. A faixa é do percentil 10 ao 90, arredondada para fora de 5 em 5 min, com largura mínima de 10 min.
- **Estabilidade**: a semente sai do dia de serviço e do minuto, e o resultado fica em cache por até 60 s ou até a fila ou o salão mudarem. A faixa não treme entre duas consultas.

### Relógio do sistema

`seatline:tick`, agendado a cada minuto (`schedule:work` no desenvolvimento, cron em produção), faz nesta ordem: vence chamadas, marca não comparecimento de reserva (se `auto_no_show`), estende permanência, reenvia avisos pendentes (até 5 tentativas) e grava `venues.last_tick_at`. Cada passo é `UPDATE` condicional, então rodar duas vezes ou em dois processos não faz nada duas vezes.

## Decisões

Cada uma com a alternativa descartada e o motivo.

1. **A garantia é a chave única (`table_id`, `slot`).** Alternativas: restrição de exclusão por intervalo (só existe no PostgreSQL); `lockForUpdate()` e consulta de sobreposição (no SQLite não há trava de linha, e a garantia ficaria no código de quem lembrar de travar); trava única por casa (serializa tudo e ainda depende de disciplina). Com a chave, qualquer caminho de escrita, até um `INSERT` à mão, esbarra no banco. Medido em `docs/prototipo/`: 40 processos, 3 rodadas, SQLite 3.54 e PostgreSQL 18.7, sempre 1 reserva por mesa e horário. A versão que consulta e grava deixou passar de 3 a 7 no SQLite; no PostgreSQL, 2 em uma das três rodadas e 1 nas outras duas, porque ali a janela é curta. A contraprova do produto força a intercalação com uma barreira, para falhar sempre.
2. **Tempo em inteiro UTC; hora local só na borda.** Alternativa: `DATETIME` no fuso da casa. Na noite em que o relógio volta, a comparação por hora local não vê uma sobreposição real (medido no protótipo: A das 01:45 com 60 min e B no segundo 01:15 com 30 min). Inteiro também evita a conversão de fuso que o `TIMESTAMP` do MySQL faz por sessão. `config/app.php` fixa `timezone = UTC`.
3. **Quarto de hora fixo.** Alternativa: 5 min (três vezes mais linhas, sem ganho para restaurante) ou intervalo por casa (a chave deixaria de ser comparável se a casa mudasse o ajuste). O que a casa ajusta é o intervalo em que oferece horários (15 ou 30). No pior caso, 60 mesas com 16 horas de turno são 3.840 linhas por dia, apagadas depois de 2 dias.
4. **Dia de serviço.** Reserva e fila pertencem à data em que o turno abriu, não à data do calendário. Alternativa: data do início da reserva (parte o jantar em dois à meia-noite). A janela real do turno sai de `SlotClock`, que converte abertura e fechamento locais em instantes e caminha em minutos reais; por isso o turno da noite em que o relógio volta tem 1 hora a mais, e nenhum horário inexistente é gerado.
5. **Junção cadastrada, não deduzida.** O gerente junta de 2 a 4 mesas no editor e informa a capacidade. Alternativa: deduzir pela distância no mapa (imprevisível para a recepção, e a capacidade de mesas juntas não é a soma). A junção ocupa os quartos de cada mesa dela, então a chave única continua valendo por mesa.
6. **Fila e reserva ocupam a mesa pelo mesmo caminho.** O grupo chamado ou sentado sem reserva vira uma linha em `reservations` com `source = waitlist`. Alternativa: tabela de ocupação separada (dois lugares escrevendo em `table_slots`).
7. **Faixa de espera por sorteio sobre permanências medidas.** Alternativas: posição vezes giro médio (no protótipo acertou em ±5 min de 6% a 12% das vezes); percentis fixos por mesa (somar o percentil 80 de todas as mesas é pessimista demais, o 20 é otimista demais). Medido em `docs/prototipo/`: 79% das esperas dentro da faixa com a noite no ritmo do histórico; com a noite 15% mais lenta, 73% com o ritmo da noite e 64% sem ele. Por isso o ritmo da noite entra na v1.
8. **Atualização por consulta (`wire:poll`).** Alternativa: websocket com Reverb (mais um processo para instalar e vigiar, sem ganho perceptível numa fila de restaurante). A página do cliente consulta a cada 10 s e a visão do turno a cada 5 s; em aba em segundo plano o Livewire espaça as consultas.
9. **Uma casa por instalação.** Alternativa: várias unidades com isolamento por inquilino. Fica fora da v1; nenhuma tabela leva `venue_id` de enfeite.
10. **Avisos por caixa de saída.** O aviso é gravado na mesma transação da mudança de estado e entregue depois do commit; o `tick` repete a falha. Alternativa: fila do Laravel (com `sync`, a falha de envio estoura dentro da reserva; com `database`, exige um worker a mais). O mailer padrão do desenvolvimento é `log`; o painel mostra o texto de cada aviso, então dá para conferir sem servidor de e-mail.
11. **Relógio do sistema em um comando.** Alternativa: mudar estado quando alguém lê a tela (escrita em requisição de leitura e nada acontece com a tela fechada). O risco de o agendador parar é mostrado no painel (critério 36).
12. **Entrada da equipe com o `Auth` do Laravel**, um componente de login e `RateLimiter`. Alternativa: Fortify ou Breeze (cadastro, recuperação de senha e telas que a v1 não usa). Usuário novo é criado por comando.
13. **Mapa em SVG montado no servidor.** Cada mesa é um botão dentro do SVG, com rótulo acessível. Alpine (que já vem com o Livewire) só no arrastar do editor, com alternativa por teclado. Alternativa: canvas ou biblioteca de desenho (dependência nova, acessibilidade pior).
14. **Bloqueio conferido na leitura e de novo dentro da transação.** Alternativa: o bloqueio ocupar quartos de todas as mesas (milhares de linhas, e mesa criada depois escaparia). Limite conhecido: em PostgreSQL e MySQL, uma reserva feita no mesmo instante em que o bloqueio é criado pode passar; por isso a tela do bloqueio lista as reservas do período depois de salvar.
15. **Segredo de cliente guardado como hash (SHA-256).** Alternativa: guardar o segredo (um vazamento do banco daria acesso a cancelar reservas).
16. **QR com `bacon/bacon-qr-code`.** Sem WhatsApp e SMS, o QR é o jeito de o link chegar ao celular de quem não informou e-mail. Alternativa: escrever um codificador (errado e caro).
17. **PostgreSQL local com `embedded-postgres`, MySQL só no CI.** Alternativa: Docker (o serviço não está rodando neste Mac e ligá-lo depende do dono). MySQL fica marcado como não testado até o CI rodar.
18. **CSP com nonce e `csp_safe` do Livewire desde a T1.** Alternativa: ligar depois (no modo seguro as expressões do Alpine são restritas; ligar no fim quebraria telas prontas). `style-src-attr 'unsafe-inline'` fica liberado só para posição e tamanho das mesas no SVG.
19. **Relógio de demonstração.** `SEATLINE_DEMO_START` desloca o relógio da aplicação para que a casa de exemplo esteja sempre no meio de um jantar; nos testes, `SEATLINE_FAKE_NOW` congela. Os dois são ignorados em `APP_ENV=production`. O domínio recebe o instante por parâmetro e nunca lê o relógio.
20. **Vídeo por captura de quadros do Chrome (CDP) e `ffmpeg` do sistema.** Alternativa: `recordVideo` do Playwright (pede o `ffmpeg` dele, que não está baixado neste Mac).
21. **Build e teste de navegador com fila própria.** `vez seatline 1` na frente de `npm run build` e `npm run e2e`, porque escrevem em `public/build` e sobem servidor; a fila `pesado` sozinha deixa dois rodarem juntos.

## Segurança

- **Entrada pública**: validação no servidor em toda ação; limite de tentativas por endereço em reservar, entrar na fila e abrir link de cliente; limite de reservas ativas por contato (`contact_hash`, hash do e-mail ou telefone normalizado); máximo de pessoas por reserva pública; campo isca no formulário.
- **Links de cliente**: 32 bytes aleatórios em base64url; no banco só o hash; resposta 404 idêntica para segredo errado; `noindex` e `Referrer-Policy: no-referrer` nessas páginas.
- **Equipe**: sessão do Laravel, senha com hash padrão, `RateLimiter` na entrada, papel conferido por `Gate` em rota e em ação do Livewire (propriedade pública nunca decide permissão).
- **Cabeçalhos**: CSP (`script-src 'self'` e nonce), `X-Content-Type-Options`, `frame-ancestors 'none'`.
- **Dados pessoais**: guardados só nome e um contato; nunca em log (o log leva o id); `seatline:prune` anonimiza depois de `retention_days`. A casa de exemplo é toda gerada.
- **Sem segredo em arquivo**: `.env.example` sem valores reais; o acesso de exemplo é gerado e impresso pelo semeador.
- **Dependências**: registros oficiais, versão exata, `composer audit` e `npm audit` no CI.

## Falhas

| O que acontece | O que o sistema faz |
|---|---|
| Dois pedidos para a mesma mesa e horário | um ganha; o outro tenta a próxima candidata ou recebe "acabou de lotar" |
| Falha no meio da gravação da reserva | a transação desfaz reserva, aviso e quartos; nenhuma reserva fica com parte dos quartos |
| Envio repetido do formulário | `idempotency_key` devolve a reserva já criada |
| E-mail fora do ar | reserva vale; aviso fica `failed`, é repetido pelo `tick` até 5 vezes e aparece em Avisos |
| Agendador parado | painel mostra o aviso com a última passada; chamadas e atrasos continuam visíveis pelo horário, só não mudam de estado sozinhos |
| Banco ocupado (SQLite) | WAL, `busy_timeout` de 5 s e `BEGIN IMMEDIATE`; passou disso, erro com mensagem e log |
| Impasse (MySQL) | a mesma candidata é repetida até 3 vezes |
| Grupo fica além do previsto | segura a mesa enquanto livre; colidiu com reserva, alerta e oferta de mover |
| Mesa ou junção desativada com reservas | lista as afetadas; as reservas continuam valendo até a recepção mover |
| Bloqueio sobre reservas existentes | lista as reservas; nada é cancelado sozinho |
| Estimativa sem histórico | permanência configurada com folga, marcada como inicial |
| Cliente sem JavaScript ou com aba em segundo plano | a página mostra o estado da carga e o botão de atualizar |
| Erro de escrita em qualquer serviço | `try/catch`, `Log::channel('seatline')` com mensagem fixa (`[ERRO] ...`) e a exceção no contexto, aviso na tela |

## Portas e processos

Só em `127.0.0.1`. Quem sobe, encerra pelo PID, em `finally` ou `trap`, e confere no fim.

| Porta | Uso |
|---|---|
| 4370 | `composer dev` (servidor e agendador) |
| 4371 | PostgreSQL de teste (`tools/pg`) |
| 4372 | servidor do teste de navegador (padrão de `E2E_PORT`) |
| 4373 | servidor do teste de navegador da segunda tarefa em paralelo |
| 4374 | `site/` servido para o teste da página |
| 4375 a 4379 | livres |

## Direção visual

Pedido do dono: toalha branca, verde-garrafa e latão; o mapa do salão à noite é a imagem principal.

**A ideia que só serve a este projeto: a toalha e a vela.** O salão é visto de cima, à noite. Cada mesa é uma toalha branca. Mesa ocupada tem a vela acesa: um halo quente sobre a toalha. Mesa livre é a toalha no escuro. Reserva próxima é uma plaqueta de latão com o horário. Grupo chamado é um aro de latão que respira. Mesas juntas são ligadas por uma barra de latão. Olhar o mapa é saber quantas velas estão acesas.

- **Painel da equipe**: sempre noturno. O mapa ocupa o centro e a maior área; em volta, quem chega e a fila; embaixo, a linha do tempo com o controle de horário. Densidade de ferramenta: linhas de 32 px, números tabulares, nada de cartão decorativo.
- **Páginas do cliente**: o cardápio. Fundo de linho, tinta verde, filete duplo de latão no topo e no pé, cantos quase vivos. A página da fila é uma comanda: a posição em Bodoni, grande, e a faixa de espera logo abaixo.
- **Página do projeto (`site/`)**: a primeira dobra é o mapa à noite, com o controle de horário reproduzindo uma noite gravada do produto: as velas acendem e apagam conforme o turno anda.

### Tokens

Valores de partida. A T2 confere o contraste com script e registra o que mudar.

| Token | Valor | Uso |
|---|---|---|
| `--linen` | `#F6F2E8` | fundo das páginas do cliente, toalha |
| `--linen-shade` | `#E9E2D0` | dobra da toalha, campo desabilitado |
| `--ink` | `#14211C` | texto sobre linho |
| `--bottle-950` | `#06140F` | piso do salão à noite, fundo do painel |
| `--bottle-900` | `#0A2219` | painéis laterais |
| `--bottle-800` | `#0F3B2E` | verde-garrafa: botão principal, cabeçalho do cliente |
| `--bottle-600` | `#1F6B52` | link e foco sobre linho (5,8:1) |
| `--brass-300` | `#E3C97F` | texto e número sobre o escuro (acima de 7:1) |
| `--brass-500` | `#B8923A` | filete, aro, barra de junção, plaqueta; nunca texto pequeno |
| `--brass-700` | `#76591A` | texto de latão sobre linho (acima de 4,5:1) |
| `--candle` | `#FFD27A` | halo da mesa ocupada |
| `--mist` | `#A9B8B0` | texto secundário sobre o escuro |
| `--ember` | `#D9603B` no escuro, `#A63D1C` no linho | atrasada, conflito, erro; sempre com ícone e texto |

- **Tipografia**: títulos, posição na fila e número da mesa em Bodoni Moda variável (WOFF2 e `OFL.txt` em `public/fonts/`), de 40 px no celular a 88 px no computador. Texto e formulário em fonte do sistema. Horário e contagem com `font-variant-numeric: tabular-nums`.
- **Medidas**: base de 4 px; raio de 2 px (mesa redonda é círculo); filete de 1 px; alvo de toque de 44 px no celular.
- **Movimento com função**: a vela acende quando o grupo senta e apaga quando sai (300 ms); a barra de latão cresce entre as mesas que se juntam; a posição na fila troca de número; o controle de horário move o salão no tempo. Com `prefers-reduced-motion`, a troca é imediata e o aro do grupo chamado fica fixo e mais grosso.
- **Estado não depende de cor**: cada mesa leva ícone e texto do estado; a lista ao lado do mapa repete tudo para leitor de tela e para o celular.
- **Celular**: em 375 px o painel vira abas (Mapa, Chegadas, Fila, Linha do tempo); o mapa cabe na largura e amplia ao toque.
- **Ícones**: só Lucide.

## Testes

- **Domínio**: unidade pura, com instante passado por parâmetro. `SlotClock` com os fusos e datas dos critérios 12 a 15.
- **Corrida**: `tests/Corrida`, processos reais, banco em arquivo ou PostgreSQL, sem `RefreshDatabase` (a transação esconderia os dados dos outros processos) e sem `:memory:`.
- **Serviços e telas**: Pest com Livewire, em `.env.testing`.
- **Navegador**: Playwright com o Chrome instalado, sem janela, perfil em pasta temporária, servidor próprio por execução; qualquer violação de CSP ou erro de console derruba o teste.
- **Estimativa**: `seatline:wait-benchmark`, com semente fixa, também como teste.
