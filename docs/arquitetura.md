# seatline: arquitetura

Leia antes `docs/objetivo.md`. Os números entre parênteses (critério N) apontam para lá.

## Stack

Versões conferidas nos registros oficiais (Packagist e npm) em 23 e 24/12/2026. Todas travadas, com `composer.lock` e `package-lock.json` versionados. A T1 instala tudo; depois dela ninguém mexe nos dois arquivos.

| Peça | Versão | Uso |
|---|---|---|
| PHP | 8.4 | o Pest 5 exige 8.4 |
| Laravel | 13.49.0 | aplicação |
| Livewire | 4.4.13 | telas; componentes de classe (`make_command.type = class`), `csp_safe` ligado |
| bacon/bacon-qr-code | 3.1.1 (BSD-2) | QR do link da fila em SVG |
| Tailwind | 4.3.5, com `@tailwindcss/vite` 4.3.5 | tokens em `@theme` |
| Vite e laravel-vite-plugin | 8.4.5 e 3.2.2 | build |
| Pest, Larastan, Pint | 5.5.0, 3.16.0, 1.33.0 | teste, análise, estilo |
| `@playwright/test` | 1.66.1 | teste de página, prints e vídeo. No CI: Chromium, Firefox e WebKit |
| `@axe-core/playwright` | 4.14.1 (MPL-2.0, só no teste) | contraste AA e alvo de toque de 24 px |
| embedded-postgres | 18.7.0-beta.19 (PostgreSQL 18.7, MIT) | só os binários (`initdb`, `postgres`), chamados por um comando Artisan, para a prova local em PostgreSQL |
| Bodoni Moda | `@fontsource-variable/bodoni-moda` 5.3.1 (OFL-1.1) | fonte de título; o WOFF2 e a licença são copiados para `public/fonts/` |
| Lucide | `lucide-static` 1.96.0 (ISC) | ícones; só os SVG usados são copiados para componentes Blade |

Banco: SQLite 3.54 no desenvolvimento; PostgreSQL 18 e MySQL 8.4 em produção. Sem Fortify, sem Reverb, sem fila do Laravel, sem biblioteca de mapa ou de gráfico.

**Uma linguagem.** O projeto é PHP. Conferência, mídia de dados e banco de teste são comandos Artisan. A única exceção é o teste de página, em TypeScript, dentro do Playwright (prints e vídeo incluídos). Não há `.mjs`, Python nem script de shell no repositório. O JavaScript que roda no navegador (`resources/js`, `site/`) e o `vite.config.js` são da própria aplicação, não ferramenta.

**Código em inglês.** Pastas, arquivos, classes, funções, variáveis, testes, scripts do Composer e do npm, comandos, chaves de configuração, variáveis de ambiente, nomes de job do CI e texto de log. Em português: o que a pessoa lê na tela, as rotas públicas (`/reservar`, `/fila`, `/painel`), o conteúdo dos documentos e os comentários.

## Módulos

```
app/
  Domain/                  PHP puro. Não importa Illuminate, não lê relógio, banco nem config.
    SlotClock.php            instante UTC <-> quarto de hora; janela real de um turno no fuso da casa; rótulo local
    Availability.php         horários livres, dados mesas, junções, quartos ocupados, bloqueios e regras
    SeatingPlan.php          ordem das candidatas para um grupo (mesa única antes de junção, menor sobra)
    WaitEstimator.php        faixa de espera por sorteio; ritmo da noite
    NightSimulation.php      noites inventadas para o seatline:wait-benchmark
    ReservationStatus.php    enum com as transições permitidas
    WaitlistStatus.php       enum com as transições permitidas
    NoticeKind.php           tipos de aviso
  Services/
    Booking/TableHoldService.php     único lugar que escreve em table_slots
    Booking/ReservationService.php   reservar, cancelar, sentar, liberar, mover, trocar, mudar tamanho, não comparecimento
    Booking/ClosureService.php       bloqueios e as reservas que eles afetam
    Access/AttemptLimiter.php        limites por endereço e por sessão
    Waitlist/WaitlistService.php     entrar, chamar, desfazer chamada, sentar, sair, tirar, vencer chamada
    Waitlist/WaitQuoteService.php    monta a entrada do estimador, guarda a faixa mostrada, mede o acerto
    Floor/FloorService.php           mesas, junções e elementos da planta
    Notices/NoticeService.php        caixa de saída e entrega
    Shift/ShiftBoardService.php      dados prontos do salão, das reservas e do relatório para um instante
  Livewire/
    Booking/     Form, Show                      reserva pública e página da reserva
    Waitlist/    Join, Show                      entrada pela porta e página do cliente
    Staff/       Login
                 FloorView, DoorQueue            vista Salão: planta, relógio da noite, cartão da mesa; a fila na porta
                 ReservationsView, ReservationForm, Closures   vista Reservas: tabela do dia, criar reserva; bloqueios
                 RearrangesReservations          mover e mudar pessoas, igual no Salão e em Reservas
                 ReportView, Notices             vista Relatório: acerto, faltas; avisos
                 FloorEditor, Settings           do gerente: planta e ajustes
  Console/       InstallCommand, UserCommand, TickCommand, PruneCommand, WaitBenchmarkCommand
  Console/Dev/   WithPostgresCommand, VerifyInstallCommand, VerifyReleaseCommand, RecordNightCommand
                 (registrados só fora de produção)
  Http/Middleware/SecurityHeaders.php            CSP com nonce e cabeçalhos
  Models/        Venue, ServicePeriod, DiningTable, TableCombination, Reservation, WaitlistEntry, Closure, Notice, User
  Mail/          ReservationConfirmed, ReservationCancelled, WaitlistJoined, WaitlistCalled
routes/          web.php (público), staff.php (equipe, em /painel), console.php (agenda)
tests/           Unit/Domain, Feature/**, Race (processos reais)
e2e/             Playwright: booking, floor, shift, waitlist, journey, layout, site; support/; media/
site/            página estática, sem build
```

A regra de dependência: `Livewire` e `Console` chamam `Services`; `Services` usam `Models` e `Domain`; `Domain` não conhece ninguém. Interface só entra com segunda implementação real; hoje não há nenhuma.

Comandos, todos com o prefixo `seatline:`:

| Comando | Para quê |
|---|---|
| `install` | cria a casa (nome e fuso) e o primeiro gerente; senha digitada, nunca impressa nem em log (critério 3) |
| `user` | cria ou troca a senha de um acesso (gerente ou recepção) |
| `tick` | relógio do sistema, a cada minuto |
| `prune` | anonimiza e apaga quartos antigos |
| `wait-benchmark` | mede a estimativa com semente fixa (critério 28) |
| `with-postgres -- <comando>` | sobe o PostgreSQL de teste numa pasta de `mktemp`, na porta 4371, roda o comando com o banco apontado para ele e encerra pelo PID, em `finally` |
| `verify-install` | copia o repositório para uma pasta temporária, roda `composer setup`, sobe, confere `/reservar` e `/painel`, encerra (critério 1) |
| `verify-release` | confere arquivos de comunidade, licença, workflows, mídia e a ausência de caminho, usuário ou nome do dono em arquivo e em `git log` (critério 50). O usuário e o nome são lidos do sistema na hora, ou de uma variável de ambiente; nenhum valor fica gravado, e o próprio comando passa pela conferência |
| `record-night` | roda a casa de exemplo quarto a quarto e grava o estado do salão em `site/media/night.json` |

## Dados

Tempo é sempre inteiro. `slot` é o instante UTC em segundos dividido por 900 (quarto de hora). Não existe coluna de data e hora local.

| Tabela | Colunas que importam |
|---|---|
| `venues` (uma linha) | `name`, `phone`, `timezone` (IANA), `offer_interval_minutes` (15 ou 30), `min_notice_minutes`, `horizon_days`, `max_party_online`, `cancel_until_minutes`, `reservation_tolerance_minutes`, `call_tolerance_minutes`, `auto_no_show` (bool), `stay_minutes_small`, `_medium`, `_large`, `_xlarge` (1 a 2, 3 a 4, 5 a 6, 7 ou mais), `max_active_per_contact`, `retention_days`, `fixtures` (JSON: retângulos com rótulo, como balcão e entrada), `booking_sequence` (inteiro; trava da criação de reserva), `last_tick_at` |
| `service_periods` | `weekday` (0 a 6), `name`, `opens_at` e `closes_at` (minutos desde 00:00 no relógio local; fechamento menor ou igual à abertura quer dizer dia seguinte), `last_seating_minutes` |
| `dining_tables` | `label`, `min_seats`, `max_seats`, `shape` (round, square, rect), `x`, `y`, `width`, `height`, `rotation`, `is_active`, `seated_reservation_id` (nulo quer dizer sem grupo sentado) |
| `table_combinations` e `combination_table` | `name`, `min_seats`, `max_seats`, `is_active`; pivô com as mesas |
| `reservations` | `token_hash` (único), `token_encrypted` (cast `encrypted`), `idempotency_key` (único, nulo), `source` (public, staff, walk_in, waitlist), `guest_name`, `guest_email`, `guest_phone`, `contact_hash`, `party_size`, `start_slot`, `slot_count`, `business_date`, `service_period_id`, `status`, `revision` (inteiro), `table_label` (texto pronto, por exemplo "4+5"), `seated_at`, `left_at`, `cancelled_at`, `no_show_at`, `notes` |
| `table_slots` | `table_id`, `slot`, `reservation_id`; **chave primária (`table_id`, `slot`)**; índice em `reservation_id` |
| `waitlist_entries` | `token_hash` (único), `token_encrypted`, `source` (door, staff), `guest_name`, `guest_email`, `guest_phone`, `party_size`, `business_date`, `status`, `joined_at`, `called_at`, `call_expires_at`, `seated_at`, `closed_at`, `reservation_id`, `quoted_low_minutes`, `quoted_high_minutes`, `quote_is_initial` |
| `closures` | `starts_on`, `ends_on` (datas do dia de serviço), `service_period_id` (nulo quer dizer o dia todo), `reason`, `created_by` |
| `notices` | `kind`, `status` (pending, sent, failed, link_only), `attempts`, `next_attempt_at`, `last_error` (só a classe da exceção), `reservation_id`, `waitlist_entry_id`, `sent_at` |
| `users` | `name`, `email`, `password`, `role` (manager, host) |

Três coisas que as tabelas não guardam, de propósito:

- **O segredo do link em claro.** `token_hash` (SHA-256) serve à busca; `token_encrypted` é o segredo cifrado com a chave da aplicação e serve para remontar o link no envio repetido, no aviso e no QR (critérios 9 e 43).
- **O aviso pronto.** `notices` não guarda destinatário, assunto, corpo nem link. Na entrega e na tela de Avisos, o texto é montado do `kind` e da reserva ou da entrada da fila. Assim o aviso não tem dado pessoal para vazar ou anonimizar.
- **As mesas da reserva.** Antes de sentar, as mesas são as dos quartos dela em `table_slots`. Sentada, são as mesas com `seated_reservation_id` igual a ela. Depois, fica o texto `table_label`.

`contact_hash` é HMAC-SHA-256 do e-mail (ou do telefone, se não houver e-mail) normalizado, com a chave da aplicação. Hash simples de telefone se descobre testando todos os números.

Estados e transições (`CHECK` nos três bancos para o conjunto de valores; a transição é `UPDATE ... WHERE status = <anterior>` e vale pelas linhas afetadas):

- Reserva: `booked` → `seated` → `completed`; `booked` → `cancelled`; `booked` → `no_show`. Nada sai de `completed`, `cancelled` ou `no_show`. Grupo sem reserva nasce `seated`.
- Fila: `waiting` → `called` → `seated`; `waiting` → `seated` (a recepção senta direto); `called` → `no_show`; `called` → `waiting` (a recepção desfaz a chamada); `waiting` ou `called` → `left` (o cliente saiu) ou `removed` (a recepção tirou).

Quartos antigos (`slot` de mais de 2 dias) são apagados pelo `seatline:prune`. O histórico fica em `reservations`.

## Regras de escrita

Valem para todo caminho de código. Cada uma tem teste de corrida com processos reais.

1. **Só `TableHoldService` escreve em `table_slots`**, sempre em ordem de (`table_id`, `slot`). A chave única é a garantia; nenhuma consulta antes vale como garantia (critério 11).
2. **Operação sobre reserva que já existe começa pela linha da reserva.** O primeiro comando da transação é `UPDATE reservations SET revision = revision + 1 [, status = ...] WHERE id = ? AND status = <esperado>`. Nenhuma linha afetada: a operação desiste e a tela diz que a reserva mudou. Isso vale para sentar, liberar, cancelar, não comparecimento, mover, mudar tamanho e estender. Em PostgreSQL e MySQL esse `UPDATE` segura a linha até o fim da transação; quem chega depois espera e encontra o estado novo (critério 19). `revision` existe porque o MySQL conta zero linhas afetadas quando o valor não muda.
3. **Mover e mudar tamanho apagam antes de inserir.** Na mesma transação: apaga os quartos da reserva do quarto atual em diante, depois insere os novos. Se os novos colidem, a transação inteira é desfeita e os antigos voltam. Os quartos passados de quem já está sentado ficam (critério 19).
4. **Sentar toma a mesa no banco.** Para cada mesa, em ordem de `id`: `UPDATE dining_tables SET seated_reservation_id = ? WHERE id = ? AND seated_reservation_id IS NULL`. Nenhuma linha afetada: desfaz tudo e responde "mesa 4 ainda ocupada: libere ou mova". Liberar e mover limpam a coluna na mesma transação. Chamar da fila confere a mesma coluna antes de segurar os quartos. A planta mostra ocupada por essa coluna, não pelos quartos (critério 18).
5. **Toda saída de `called` que não seja `seated`** (venceu, saiu, foi tirado, chamada desfeita) cancela a reserva de apoio e apaga os quartos dela na mesma transação. O não comparecimento de reserva, no `tick`, ignora `source = waitlist`: quem decide a chamada é só `call_expires_at` (critério 32).
6. **Violação de chave única é relida antes de decidir.** Se existe reserva com a mesma `idempotency_key`, é envio repetido: devolve a reserva que já existe. Só quando não existe é que a violação veio de `table_slots` e a próxima candidata é tentada (critério 9).
7. **`book()` (reserva pelo link ou pela recepção) e a criação de bloqueio começam pela trava da casa**: `UPDATE venues SET booking_sequence = booking_sequence + 1`. Dentro dela a reserva confere de novo o bloqueio e o limite por contato, que são "consulta e grava" e não têm chave única que os proteja (critérios 10 e 38). A trava não é a garantia das mesas: sentar, sentar sem reserva, chamar e mover não passam por ela e continuam protegidos pela chave.
8. **Impasse repete.** Toda transação usa `DB::transaction($callback, 3)`, que repete em impasse e em falha de serialização: 40P01 e 40001 no PostgreSQL, 1213 no MySQL. O teste de troca cruzada confere nos bancos que rodam.
9. **Aviso é pego antes de ser enviado.** `UPDATE notices SET attempts = attempts + 1, next_attempt_at = <próximo> WHERE id = ? AND status = 'pending' AND attempts = <lido> AND next_attempt_at <= <agora>`. Só envia quem afetou a linha (critério 39).

## Fluxo de dados

### Reservar (público e recepção)

1. `Booking\Form` recebe data, pessoas e horário. Propriedade pública é fronteira de confiança: tudo é validado de novo na ação.
2. `ReservationService::book()` lê `Venue`, turnos, bloqueios, mesas, junções e os quartos ocupados do dia de serviço, e pede a `Availability` se aquele início é oferecido (turno, antecedência, horizonte, bloqueio, tamanho). Não é: recusa sem gravar (critério 8).
3. `SeatingPlan` devolve as candidatas em ordem.
4. Para cada candidata, uma transação: trava da casa; confere bloqueio e limite por contato; grava a reserva e o aviso; `TableHoldService::hold()` insere um `table_slots` por mesa e por quarto.
5. Violação de chave: regra 6. Nenhuma candidata sobrou: `NoTableAvailable`. A tela diz que o horário acabou de lotar e recarrega os horários.
6. Depois do commit, `NoticeService::deliver()` tenta o e-mail uma vez, com prazo de 5 s no SMTP. Falha fica no aviso e o `tick` tenta de novo.

`idempotency_key` vem de um campo gerado na carga do formulário. O envio repetido devolve a reserva e leva à mesma página, com o link remontado de `token_encrypted`.

A recepção usa o mesmo `book()` com opções: sem o máximo do link, sem antecedência mínima, sem limite por contato e com a mesa escolhida, se ela quiser (critério 35). Turno, bloqueio e chave única valem igual.

### Sentar, liberar, mover, permanecer

- **Sentar**: `booked` → `seated` (regra 2), toma as mesas (regra 4). Se chegou cedo, os quartos entre agora e o início são inseridos; se algum está ocupado, nada muda e a tela diz até que horas.
- **Sentar sem reserva**: uma transação cria a reserva já `seated` (`source = walk_in`), toma as mesas e segura os quartos da permanência. Mesa com reserva dentro da permanência é recusada com o horário da reserva.
- **Liberar**: `seated` → `completed`, grava `left_at`, limpa `seated_reservation_id` e apaga os quartos a partir do quarto atual. A mesa fica livre na hora.
- **Mover ou mudar tamanho**: regras 2, 3 e 4. Trocar duas reservas de mesa é `rearrange()`, numa transação só (`docs/decisions/T3.md`). Se os quartos novos colidem ou a mesa nova tem grupo sentado, nada muda.
- **Permanecer**: a cada passada, o `tick` insere o próximo quarto de cada grupo sentado cujo tempo acabou (regra 2). Se o quarto já é de outra reserva, não insere: o salão mostra o conflito para a reserva seguinte e oferece mover (critério 37). O grupo continua sentado e a mesa continua tomada pela coluna, mesmo sem quartos e mesmo com o `tick` parado.
- **Cancelar e não comparecimento**: mudam o estado (regra 2) e apagam todos os quartos da reserva.

### Fila

1. `WaitlistService::join()` cria a entrada com segredo próprio. `WaitQuoteService` calcula a faixa de todos os grupos de uma vez e grava em `quoted_*` a faixa que este cliente viu ao entrar.
2. A página do cliente consulta a cada 10 s (`wire:poll.10s`). A posição é o número de entradas `waiting` ou `called` com `id` menor, mais 1. Por isso desfazer uma chamada não empurra ninguém, e duas entradas no mesmo segundo têm posições diferentes (critério 30).
3. `WaitlistService::call(entry, candidata)`, numa transação: `waiting` → `called` com `call_expires_at`; confere que nenhuma mesa da candidata tem grupo sentado; cria a reserva de apoio (`source = waitlist`, `booked`, início no quarto atual) e segura os quartos; grava o aviso. Duas recepções na mesma mesa: uma recebe a violação da chave e a mensagem "a mesa acabou de ser ocupada" (critério 17).
4. Chegou: `seated` na entrada e na reserva de apoio, com as mesas tomadas (regra 4). Qualquer outra saída: regra 5.

### Estimativa de espera

`WaitQuoteService` monta a entrada e `WaitEstimator` (puro) devolve a faixa de cada grupo:

- **Permanências medidas**: `left_at - seated_at` das reservas concluídas nos últimos 60 dias, por tamanho de grupo (1 a 2, 3 a 4, 5 a 6, 7 ou mais). Com menos de 30 em um tamanho, usa a permanência configurada vezes um fator sorteado entre 0,7 e 1,3, e marca a faixa como inicial.
- **Mesa ocupada** (a que tem `seated_reservation_id`): sorteia uma permanência entre as medidas que são maiores que o tempo que o grupo já está sentado. Se menos de 5 forem maiores, sorteia de 5 a 30 min. Nunca supõe que a mesa sai agora.
- **Reservas futuras**: a mesa só serve à fila se nenhuma reserva começa dentro da permanência configurada; senão, só depois dela.
- **Ritmo da noite**: fator `f` entre 0,7 e 1,4 que faz o número de grupos que já saíram hoje bater com o esperado pelo histórico esticado por `f`, puxado para 1 quando há poucos grupos (`n / (n + 10)`). Com menos de 6 grupos sentados no dia, `f = 1`.
- **Sorteio**: 200 rodadas. Em cada uma, cada mesa que vaga vai para o primeiro da fila que cabe nela; um grupo pequeno pode passar um grande que espera a junção, que só libera quando a última mesa dela libera. A faixa é do percentil 10 ao 90, arredondada para fora de 5 em 5 min, com largura mínima de 10 min.
- **Estabilidade**: a semente sai do dia de serviço e do minuto, e o resultado fica em cache por até 60 s ou até a fila ou o salão mudarem. A faixa não treme entre duas consultas.
- **Acerto**: a espera real é `called_at - joined_at` (ou `seated_at - joined_at` de quem foi sentado direto). Acertou quando ela cai dentro da faixa gravada na entrada.

### Avisos

O aviso nasce `pending` (ou `link_only`, sem e-mail) na mesma transação da mudança de estado, com `attempts = 0` e `next_attempt_at` igual a agora. A entrega acontece depois do commit e no `tick`, sempre pela regra 9. Deu certo: `sent`. Falhou: continua `pending`, com a classe da exceção em `last_error`, e a próxima tentativa fica para 1, 5, 15 e 60 min depois. Na quinta falha vira `failed`. Reenviar à mão devolve o aviso a `pending` com `next_attempt_at` igual a agora e passa pelo mesmo caminho. Limite conhecido: se o processo cair entre o envio e a marca de `sent`, o aviso sai de novo na tentativa seguinte.

### Relógio do sistema

`seatline:tick`, agendado a cada minuto (`schedule:work` no desenvolvimento, cron em produção), faz nesta ordem: vence chamadas, marca não comparecimento de reserva (se `auto_no_show`, nunca de `source = waitlist` e só quando a mesa dela está sem outro grupo há uma tolerância inteira), estende permanência, entrega avisos pendentes e grava `venues.last_tick_at`. Cada passo é uma transação curta com `UPDATE` condicional, então rodar duas vezes ou em dois processos não faz nada duas vezes.

### Limpeza

`seatline:prune`, uma vez por dia: nas reservas e entradas de fila com dia de serviço mais antigo que `retention_days`, apaga `guest_name`, `guest_email`, `guest_phone`, `notes`, `contact_hash`, `token_hash`, `token_encrypted` e `idempotency_key`; nos avisos delas, apaga `last_error`. Mantém tamanho do grupo, horários e durações. Apaga os quartos com mais de 2 dias. Com isso a contagem de faltas de um contato cobre só o prazo de retenção.

## Decisões

Cada uma com a alternativa descartada e o motivo.

1. **A garantia é a chave única (`table_id`, `slot`).** Alternativas: restrição de exclusão por intervalo (só existe no PostgreSQL); `lockForUpdate()` e consulta de sobreposição (no SQLite não há trava de linha, e a garantia ficaria no código de quem lembrar de travar); trava única por casa (ainda depende de disciplina). Com a chave, qualquer caminho de escrita, até um `INSERT` à mão, esbarra no banco. Medido em `docs/prototype/`: 40 processos, 3 rodadas, SQLite 3.54 e PostgreSQL 18.7, sempre 1 reserva por mesa e horário. A versão que consulta e grava deixou passar de 3 a 7 no SQLite; no PostgreSQL, 2 em uma das três rodadas e 1 nas outras duas, porque ali a janela é curta. A contraprova do produto força a intercalação com uma barreira, para falhar sempre.
2. **Tempo em inteiro UTC; hora local só na borda.** Alternativa: `DATETIME` no fuso da casa. Na noite em que o relógio volta, a comparação por hora local não vê uma sobreposição real (medido no protótipo: A das 01:45 com 60 min e B no segundo 01:15 com 30 min). Inteiro também evita a conversão de fuso que o `TIMESTAMP` do MySQL faz por sessão. `config/app.php` fixa `timezone = UTC`.
3. **Quarto de hora fixo.** Alternativa: 5 min (três vezes mais linhas, sem ganho para restaurante) ou intervalo por casa (a chave deixaria de ser comparável se a casa mudasse o ajuste). O que a casa ajusta é o intervalo em que oferece horários (15 ou 30). No pior caso, 60 mesas com 16 horas de turno são 3.840 linhas por dia, apagadas depois de 2 dias.
4. **Dia de serviço.** Reserva e fila pertencem à data em que o turno abriu, não à data do calendário. Alternativa: data do início da reserva (parte o jantar em dois à meia-noite). A janela real do turno sai de `SlotClock`, que converte abertura e fechamento locais em instantes e caminha em minutos reais; por isso o turno da noite em que o relógio volta tem 1 hora a mais, e nenhum horário inexistente é gerado.
5. **Junção cadastrada, não deduzida.** O gerente junta de 2 a 4 mesas no editor e informa a capacidade. Alternativa: deduzir pela distância na planta (imprevisível para a recepção, e a capacidade de mesas juntas não é a soma). A junção ocupa os quartos de cada mesa dela, então a chave única continua valendo por mesa.
6. **Fila e reserva ocupam a mesa pelo mesmo caminho.** O grupo chamado ou sentado sem reserva vira uma linha em `reservations`. Alternativa: tabela de ocupação separada (dois lugares escrevendo em `table_slots`).
7. **Faixa de espera por sorteio sobre permanências medidas.** Alternativas: posição vezes giro médio (no protótipo acertou em ±5 min de 6% a 12% das vezes); percentis fixos por mesa (somar o percentil 80 de todas as mesas é pessimista demais, o 20 é otimista demais). Medido em `docs/prototype/`: 79% das esperas dentro da faixa com a noite no ritmo do histórico; com a noite 15% mais lenta, 73% com o ritmo da noite e 64% sem ele. Por isso o ritmo da noite entra na v1.
8. **Atualização por consulta (`wire:poll`).** Alternativa: websocket com Reverb (mais um processo para instalar e vigiar, sem ganho perceptível numa fila de restaurante). A página do cliente consulta a cada 10 s e o salão a cada 5 s; em aba em segundo plano o Livewire espaça as consultas.
9. **Uma casa por instalação.** Alternativa: várias unidades com isolamento por inquilino. Fica fora da v1; nenhuma tabela leva `venue_id` de enfeite.
10. **Avisos por caixa de saída, sem texto guardado.** O aviso é gravado na mesma transação da mudança de estado e entregue depois do commit; o `tick` repete a falha. Alternativa: fila do Laravel (com `sync`, a falha de envio estoura dentro da reserva; com `database`, exige um worker a mais). Alternativa para o texto: guardar destinatário, corpo e link em `notices` (o segredo do link ficaria em claro e o dado pessoal em mais uma tabela). O mailer padrão do desenvolvimento é `log`; a tela de Avisos mostra o texto montado, então dá para conferir sem servidor de e-mail.
11. **Relógio do sistema em um comando.** Alternativa: mudar estado quando alguém lê a tela (escrita em requisição de leitura e nada acontece com a tela fechada). O risco de o agendador parar é mostrado no painel (critério 40), e a ocupação da mesa não depende dele (regra 4).
12. **Entrada da equipe com o `Auth` do Laravel**, um componente de login e `RateLimiter`. Alternativa: Fortify ou Breeze (cadastro, recuperação de senha e telas que a v1 não usa). A casa e os acessos nascem por comando (`seatline:install`, `seatline:user`), porque o semeador de exemplo não roda em produção.
13. **Planta em SVG montada no servidor.** Cada mesa é um botão dentro do SVG, com rótulo acessível, posicionada pelos atributos `x`, `y`, `width`, `height` e `transform`, que não são estilo. Alpine (que já vem com o Livewire) só no arrastar do editor e do relógio da noite, com alternativa por teclado. Alternativa: canvas ou biblioteca de desenho (dependência nova, acessibilidade pior).
14. **Bloqueio e limite por contato dentro da trava da casa** (regra 7). Alternativa para o bloqueio: ocupar quartos de todas as mesas (milhares de linhas, e mesa criada depois escaparia). Alternativa para o limite: contar e gravar sem trava (dois pedidos no mesmo instante passam os dois) ou uma linha por contato (mais uma tabela e um contador para manter). A trava põe em fila só a criação de reserva de uma casa, que dura milissegundos. Teto conhecido: uma casa com centenas de reservas novas por minuto; a saída é a linha por contato.
15. **Segredo de cliente: hash para buscar, cifrado para remontar.** Alternativa: só o hash (o produto precisa do link depois: no envio repetido, no aviso da chamada e no QR da recepção) ou o segredo em claro (um vazamento do banco daria acesso a cancelar reservas). Quem troca a `APP_KEY` precisa manter a antiga em `APP_PREVIOUS_KEYS`; está no README.
16. **QR com `bacon/bacon-qr-code`.** Sem WhatsApp e SMS, o QR é o jeito de o link chegar ao celular de quem não informou e-mail. Alternativa: escrever um codificador (errado e caro).
17. **PostgreSQL local com os binários do `embedded-postgres`, chamados por um comando Artisan; MySQL só no CI.** Alternativa: Docker (o serviço não está rodando neste Mac e ligá-lo depende do dono) ou um lançador em Node (segunda linguagem no projeto). Conferido no registro: o pacote da plataforma traz `native/bin/initdb`, `pg_ctl` e `postgres`. Rodam direto pelo PHP, conferido na T3. As corridas entre operações (regra 2) só aparecem em PostgreSQL e MySQL, porque o SQLite põe os escritores em fila; por isso vale ter o PostgreSQL aqui.
18. **CSP com nonce e `csp_safe` do Livewire desde a T1, sem exceção para estilo.** Alternativa: ligar depois (no modo seguro as expressões do Alpine são restritas; ligar no fim quebraria telas prontas) ou liberar `style-src-attr 'unsafe-inline'` (frouxo em todas as páginas, e a planta não precisa). Se um teste mostrar violação que não tem outra saída, a exceção entra com o motivo em `docs/decisions/`.
19. **Dois relógios falsos, nenhum em produção.** `SEATLINE_FAKE_NOW` congela o relógio nos testes (T1). `SEATLINE_DEMO_START` desloca o relógio para a casa de exemplo estar sempre no meio de um jantar (T8). O domínio recebe o instante por parâmetro e nunca lê o relógio.
20. **Vídeo pela gravação do próprio Playwright** (`recordVideo`, WebM), no CI. Alternativa: quadros do Chrome montados com `ffmpeg` (mais código para o mesmo resultado).
21. **Build e teste de navegador com fila própria.** `npm run build` e o Playwright não rodam ao mesmo tempo, porque escrevem em `public/build` e sobem servidor.
22. **Tema por cookie, escuro por padrão.** O servidor escreve `data-theme` no `<html>` a partir do cookie `theme` (`dark` ou `light`, fora da cifra de cookies e validado); sem cookie, escuro. O botão de tema é um formulário comum (`POST /tema`), que funciona sem JavaScript e sem script inline. Alternativa: seguir `prefers-color-scheme` (a maioria dos navegadores pede claro, e a ficha manda abrir no escuro) ou guardar no `localStorage` (pisca na carga e pede script antes da pintura). Em `site/`, que não tem servidor, o controle é um campo marcável lido por CSS (`:has`), com a escolha guardada por um script pequeno.
23. **A matriz de telas num teste só.** `e2e/layout.spec.ts` percorre a lista de telas de `e2e/support/screens.ts` em cada largura, tema e preferência de movimento; os três navegadores são os projetos do `playwright.config.ts`, onde as larguras também ficam. Alternativa: um projeto por combinação (72 projetos, e cada teste de fluxo rodaria 72 vezes).

## Segurança

- **Entrada pública**: validação no servidor em toda ação; máximo de pessoas por reserva pública; limite de reservas ativas por contato; campo isca no formulário.
- **Limites por endereço e por sessão** (`RateLimiter`, todos configuráveis em `config/seatline.php`):

  | Ação | Limite padrão |
  |---|---|
  | Confirmar reserva | 30 por hora por endereço |
  | Entrar na fila | 120 por hora por endereço e 3 por hora por sessão; a recepção inclui sem limite |
  | Abrir link de cliente | só segredo errado conta: 20 por hora por endereço, depois 429. Link certo nunca é barrado |
  | Entrar no painel | 5 por minuto por e-mail e endereço |

  Na porta, todos chegam pelo Wi-Fi da casa ou pelo mesmo endereço da operadora; por isso o limite da fila é alto e a consulta da própria página não conta (critério 34).
- **Proxy confiável**: atrás de proxy, sem configuração, o site inteiro divide um endereço só. `TRUSTED_PROXIES` no `.env` alimenta `trustProxies()`; vazio por padrão. O README explica.
- **Links de cliente**: 32 bytes aleatórios em base64url; no banco, hash e cifra (decisão 15); resposta 404 idêntica para segredo errado; `noindex` e `Referrer-Policy: no-referrer` nessas páginas.
- **Equipe**: sessão do Laravel, senha com hash padrão, papel conferido por `Gate` em rota e em ação do Livewire (propriedade pública nunca decide permissão).
- **Cabeçalhos**: CSP (`script-src 'self'` e nonce; `style-src 'self'` e nonce, sem estilo em atributo), `X-Content-Type-Options`, `frame-ancestors 'none'`.
- **Dados pessoais**: guardados só nome e um contato; nunca em log (o log leva o id); `seatline:prune` anonimiza depois de `retention_days`. A casa de exemplo é toda gerada.
- **Sem segredo em arquivo**: `.env.example` sem valores reais; o acesso de exemplo é gerado e impresso pelo semeador; a senha do gerente é digitada no `seatline:install`.
- **Dependências**: registros oficiais, versão exata, `composer audit` e `npm audit` no CI.

## Falhas

| O que acontece | O que o sistema faz |
|---|---|
| Dois pedidos para a mesma mesa e horário | um ganha; o outro tenta a próxima candidata ou recebe "acabou de lotar" |
| Dois envios com a mesma `idempotency_key`, em sequência ou no mesmo instante | os dois recebem a mesma reserva e a mesma página |
| Falha no meio da gravação da reserva | a transação desfaz reserva, aviso e quartos; nenhuma reserva fica com parte dos quartos |
| Sentar em mesa que ainda tem grupo sentado | recusa com "mesa 4 ainda ocupada: libere ou mova" |
| Mover enquanto o cliente cancela, ou enquanto o `tick` marca a falta | quem chega depois não acha a reserva no estado esperado e desiste; nenhum quarto fica com reserva encerrada |
| Mudar tamanho ou mover para junção que inclui a mesa atual | apaga os quartos dela antes de inserir; se colidir com outra reserva, tudo volta |
| Cliente chamado sai, é tirado ou tem a chamada desfeita | a reserva de apoio é cancelada e a mesa volta na mesma transação |
| E-mail fora do ar | reserva vale; o aviso é tentado de novo em 1, 5, 15 e 60 min e aparece em Avisos; depois vira `failed` e pode ser reenviado à mão |
| Dois processos pegam o mesmo aviso | só o que afetou a linha envia |
| Agendador parado | painel mostra o aviso com a última passada; chamadas e atrasos continuam visíveis pelo horário, só não mudam de estado sozinhos; mesa com grupo sentado continua ocupada |
| Banco ocupado (SQLite) | WAL, `busy_timeout` de 5 s e `BEGIN IMMEDIATE`; passou disso, erro com mensagem e log |
| Impasse (PostgreSQL 40P01 e 40001, MySQL 1213) | a transação é repetida até 3 vezes |
| Grupo fica além do previsto | segura a mesa enquanto livre; colidiu com reserva, alerta e oferta de mover |
| Mesa ou junção desativada com reservas | lista as afetadas; as reservas continuam valendo nela; a recepção move cada uma pela lista de Reservas, em qualquer dia |
| Bloqueio sobre reservas existentes | lista as reservas; nada é cancelado sozinho |
| Casa recém-instalada, sem mesas ou turnos | `/reservar` diz que a casa ainda não abriu reservas; o painel leva o gerente ao editor e aos ajustes |
| Estimativa sem histórico | permanência configurada com folga, marcada como inicial |
| Cliente sem JavaScript ou com aba em segundo plano | a página mostra o estado da carga e o botão de atualizar |
| Erro de escrita em qualquer serviço | `try/catch`, `Log::channel('seatline')` com mensagem fixa em inglês e a exceção no contexto, aviso na tela em português |

## Portas e processos

Só em `127.0.0.1`. Quem sobe, encerra pelo PID, em `finally`, e confere no fim.

| Porta | Uso |
|---|---|
| 4370 | `composer dev` (servidor e agendador) |
| 4371 | PostgreSQL de teste (`seatline:with-postgres`) |
| 4372 | servidor do teste de navegador (padrão de `E2E_PORT`) |
| 4373 | servidor do teste de navegador da página `site/` |
| 4374 | `site/` servido para o teste da página |
| 4375 a 4382 | as outras casas do teste de navegador (`e2e/support/scenarios.ts`) |

## Desenho

Esta é a ficha de desenho do projeto: cores, medidas, tipografia, componentes, composição, movimento e celular. Os valores estão em `resources/css/app.css`. Quem achar a ficha errada registra em `docs/decisions/` antes de mudar a tela.

**Ideia.** O salão à noite, visto de cima. Mesa ocupada fica acesa, mesa livre fica apagada. A fila de espera fica onde ela fica de verdade: na porta. Embaixo, o relógio da noite, um controle deslizante com passo de 10 minutos.

| Papel | Claro | Escuro (padrão) |
|---|---|---|
| fundo | `#F7F5EE` | `#0E1F18` |
| texto | `#14251D` | `#F3EFE3` |
| texto suave | `#4A5A50` | `#B5BFB4` |
| destaque | `#14553A` | `#C9A227` |
| sobre o destaque | `#FFFFFF` | `#1A1405` |
| linha | `#D5D2C4` | `#2B4034` |

- **Letra.** Bodoni Moda 600: 44 px no cartão de menu, 22 px nos títulos. O resto é a letra do sistema.
- **Mesa.** Contorno de latão de 1,5 px (`#C9A227` no escuro, `#8A6D00` no claro). Acesa, é preenchida com a cor de texto. Sem sombra e sem brilho difuso. Todo estado tem sinal além da cor.
- **Relógio.** Anda arrastando, pelas setas (10 min) e por Page Up e Page Down (1 h), e lê a hora em palavras. Mover troca as mesas sem transição; soltar assenta em 120 ms.
- **Composição.** A planta é a tela. À esquerda, a porta, com a fila em coluna estreita. Embaixo, o relógio, com as reservas presas nele. Tocar numa mesa troca a porta pela ficha da mesa. A navegação é um cartão de menu em pé no canto da planta, com Salão, Reservas e Relatório. Tabela só em Reservas.
- **Celular.** A planta anda com o dedo, pelas setas e por botões de direção. A fila é uma gaveta que sobe do rodapé, e o relógio fica preso embaixo.
- **Página do projeto.** A primeira dobra é a planta à noite. Depois, nesta ordem: reserva, fila de espera, a mesa vira, relatório da noite. Fecha com o salão vazio às 23h30 e o relatório.

O que este projeto acrescenta, porque a ficha não cobre:

- **Onde cada função mora nas três vistas.**

  | Vista | O que tem |
  |---|---|
  | Salão (`/painel`) | a planta como tela; a fila na porta, à esquerda; o relógio da noite embaixo, com as reservas presas nele; o cartão de menu em pé sobre a planta, com o nome da casa e as vistas; a mesa escolhida e as ações dela tomam a coluna da porta |
  | Reservas (`/painel/reservas`) | a única tabela do produto: reservas do dia de serviço, com filtro por estado; criar reserva; as faltas do contato; os bloqueios de datas |
  | Relatório (`/painel/relatorio`) | acerto da estimativa, faltas de reserva e de chamada, avisos da noite com reenviar |

  O editor da planta, os ajustes da casa, o cartaz da porta, o tema e a saída ficam num menu aberto pelo nome da casa, no alto. Não há barra lateral nem quarta vista.
- **Estados de mesa que o produto tem a mais.** A ficha traz livre, reservada com hora, ocupada, virando e fora de uso. No produto, "virando" é o grupo sentado que passou do tempo previsto, e "fora de uso" é a mesa desativada ou bloqueada. O produto acrescenta "chamada" (reservada para um grupo da fila, com a contagem) e "atrasada" (reserva cujo horário passou), que são variações de "reservada com hora" com outro ícone e outro texto, e o aviso de conflito com a reserva seguinte. Todos com sinal além da cor e só com os seis papéis da ficha.
- **Páginas do cliente.** Reserva, página da reserva, entrada na fila e página da fila são um cartão de menu na largura da tela, com os mesmos tokens e os dois temas. Na página da fila, a posição é o maior elemento.
- **Planta no celular.** A planta fica numa área que rola nos dois eixos (arrastar com o dedo é a rolagem do próprio navegador), alcançável por teclado, e a fila é a gaveta do rodapé. Os avisos do salão cabem numa linha que abre ao toque, e sobram pelo menos duas fileiras de mesas com a gaveta ou a ficha aberta.
- **Ícones.** Só Lucide.
- **Largura grande.** Em 1920 px a planta cresce; a fila e o cartão não esticam.

## Testes

- **Domínio**: unidade pura, com instante passado por parâmetro. `SlotClock` com os fusos e datas dos critérios 13 a 16.
- **Corrida**: `tests/Race`, processos reais, banco em arquivo ou PostgreSQL, sem `RefreshDatabase` (a transação esconderia os dados dos outros processos) e sem `:memory:`. No fim de cada caso roda a mesma conferência: nenhuma mesa com dois quartos iguais, nenhuma reserva com parte dos quartos, nenhum quarto futuro de reserva encerrada, nenhuma mesa com `seated_reservation_id` de reserva que não está `seated`.
- **Serviços e telas**: Pest com Livewire, em `.env.testing`.
- **Página (Playwright, TypeScript)**:
  - Projetos do `playwright.config.ts`: `chromium`, `firefox` e `webkit`, que rodam no CI, e `media`, que tira os prints. As larguras (320, 375, 768, 1024, 1440, 1920), os temas e a preferência de movimento também ficam nesse arquivo.
  - `e2e/layout.spec.ts` abre cada tela de `e2e/support/screens.ts`, em cada estado, em cada combinação, e reprova com rolagem lateral, texto cortado ou sobreposto, alvo menor que 24 px, menu ou diálogo inalcançável, imagem quebrada, erro no console e contraste abaixo de AA (axe, com as regras de WCAG 2.2 AA). Tela nova entra nessa lista na mesma tarefa em que nasce.
  - Os testes de fluxo (`booking`, `floor`, `shift`, `waitlist`, `journey`, `site`) rodam nos três navegadores, em 375 e em 1440 px.
  - `e2e/support/test.ts` derruba qualquer teste com violação de CSP ou erro de console.
  - Servidor próprio por execução, banco SQLite numa pasta de `mktemp`, perfil do navegador em pasta temporária, sem janela.
  - `e2e/media/` tira os prints de `docs/evidencias/design/` e grava o vídeo, no job `media` do CI.
- **Onde roda**: Pest em qualquer máquina; navegador só no CI, a cada envio.
- **Estimativa**: `seatline:wait-benchmark`, com semente fixa, também como teste.
