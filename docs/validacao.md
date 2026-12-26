# Validação

Cada critério de `docs/objetivo.md`, de 1 a 48, com o que o prova. Conferido em 26/12/2026, na branch `work/build`. Os critérios 49 e 50 são da etapa 5 e não entram aqui.

O roteiro para marcar à mão está em `docs/test-checklist.html`.

## Comandos e saídas

| Comando | Saída |
|---|---|
| `composer check` (SQLite) | pint sem diferença, phpstan sem erro, `Tests: 218 passed (1962 assertions)` |
| `composer race` (SQLite) | `Tests: 26 passed (162 assertions)` |
| `composer check:pg` (PostgreSQL local, por `seatline:with-postgres`) | `Tests: 1 skipped, 216 passed (1954 assertions)` |
| `composer race:pg` (PostgreSQL local) | `Tests: 26 passed (162 assertions)` |
| `npm run build` | `built in 95ms`, css 34,78 kB, js 5,18 kB |
| `php artisan seatline:verify-install` | `/reservar: 200, com "Casa Lamparim".` `/painel: 200, com "Entrar".` `Instalação conferida. Nenhum processo nem pasta sobrou.` |
| `php artisan seatline:wait-benchmark` | as três noites passaram: tabela abaixo |
| CI, run 51911748551 | verde. SQLite, PostgreSQL 18 e MySQL 8.4 (`1 skipped, 216 passed` e `26 passed` na corrida); Chromium `152 passed`, Firefox `151 passed`, WebKit `151 passed`; prints `116 passed` |

O teste a mais em `composer check` (chamada vencida sem reserva) entrou depois do run e das passadas em PostgreSQL. O teste pulado no PostgreSQL e no MySQL usa uma visão que só o SQLite recusa gravar; ele roda no SQLite.

| Noite simulada | Esperas | Dentro da faixa | Acima do teto | Número único em ±5 min |
|---|---|---|---|---|
| no ritmo do histórico | 1147 | 76% (mínimo 75%) | 16% (máximo 20%) | 10% |
| 15% mais lenta | 1111 | 73% (mínimo 65%) | 20% | 6% |
| 15% mais rápida | 1057 | 78% (mínimo 65%) | 10% | 8% |

## Critérios

Nome de arquivo sem pasta é teste do Pest em `tests/`; `*.spec.ts` é teste de navegador em `e2e/`, que só roda no CI.

| # | O que prova | Resultado |
|---|---|---|
| 1 | `seatline:verify-install` | passou |
| 2 | `InstallTest`: casa inventada; recusa em produção | passou |
| 3 | `InstallTest`: casa e gerente em produção sem mostrar a senha; outros acessos. `BookingScreenTest`: abre sem casa e sem turnos | passou |
| 4 | `AvailabilityTest` (lotado, fora do turno, passado, antecedência, bloqueio); `BookingScreenTest`: diz por escrito que não há mesa | passou |
| 5 | `BookingScreenTest`: reserva e leva à página; `NoticeTest`: confirmação depois de gravar. Entrega provada com o correio de teste, não com um servidor real | passou, com e-mail real não testado |
| 6 | `ReservationLifecycleTest` e `BookingScreenTest`: cancela até o prazo, o horário volta, depois mostra o telefone; `booking.spec.ts` | passou |
| 7 | `BookingScreenTest`; `ReservationServiceTest`: tamanho de grupo | passou |
| 8 | `BookingScreenTest`: envio adulterado; `ReservationServiceTest`: recusa e não grava | passou |
| 9 | `BookingScreenTest`: envio repetido; `BookingRaceTest`: 40 envios com a mesma chave | passou |
| 10 | `LimitsTest`; `ReservationRaceTest`: dois pedidos chegam ao limite | passou |
| 11 | `composer race`: mesma mesa, horários cruzados, 40 pedidos em 6 mesas, junções; processo que morre no meio | passou |
| 12 | `BookingRaceTest`: sem a chave única, consultar e depois gravar deixa passar | passou |
| 13 | `ReservationServiceTest`: jantar que vira o dia; `ShiftBoardTest`: depois da meia-noite | passou |
| 14 | `ClockChangeTest`: os dois 01:15 e a sobreposição real | passou |
| 15 | `ClockChangeTest`: hora que não existe, em Nova York e Lisboa | passou |
| 16 | `BookingRaceTest` nos três fusos; no CI, a suíte inteira com `TZ` em São Paulo e em Auckland | passou |
| 17 | `CallRaceTest`; `ReservationRaceTest`: mover, sentar sem reserva; `FloorViewTest`: mensagem da mesa tomada | passou |
| 18 | `ReservationLifecycleTest` e `FloorViewTest`: mesa ainda ocupada; `BookingRaceTest`: nunca dois grupos | passou |
| 19 | `ReservationRaceTest`: nenhum quarto solto; `ReservationLifecycleTest`: mesma mesa e junção que inclui a atual | passou |
| 20 | tabela de comandos acima; MySQL e os três navegadores no CI | passou |
| 21 | `FloorEditorTest`; `floor.spec.ts`: mouse e teclado nos três navegadores, dedo só no Chromium | passou |
| 22 | `FloorEditorTest`: junção; `AvailabilityTest`: mesa única antes de junção; `ReservationLifecycleTest`: grupo de sete | passou |
| 23 | `FloorEditorTest`: lista as reservas antes de tirar de uso; `ReservationLifecycleTest`: junção fora de uso | passou |
| 24 | `FloorViewTest`: nome com o estado, junção ligada, qualquer hora; `floor.spec.ts`: relógio da noite; prints | passou |
| 25 | `WaitlistScreenTest`; `DoorQueueTest`: inclui grupo e mostra o código; `waitlist.spec.ts` | passou |
| 26 | `waitlist.spec.ts`: maior texto em 320 px, atualização sozinha, sem JavaScript com estado e botão | passou |
| 27 | `WaitEstimatorTest`; `WaitQuoteTest`: estimativa inicial até a trigésima permanência | passou |
| 28 | `seatline:wait-benchmark`; `WaitQuoteTest`: noites simuladas | passou |
| 29 | `WaitQuoteTest`: quantas esperas caíram na faixa | passou |
| 30 | `WaitlistTest`: ninguém volta na fila; `WaitlistScreenTest`: explica o grupo menor | passou |
| 31 | `WaitlistTest`, `WaitlistScreenTest`; `journey.spec.ts`: a página do cliente muda sozinha | passou |
| 32 | `WaitlistTest`: devolve a mesa em todas as saídas, e a tolerância é a da chamada; `DoorQueueTest`: sugere o próximo | passou |
| 33 | `WaitlistScreenTest`: sai pelo link; `WaitlistTest` | passou |
| 34 | `WaitlistScreenTest` e `WaitlistTest`: 40 grupos do mesmo endereço em uma hora, cada um lendo a sua página | passou |
| 35 | `FloorViewTest`, `ReservationsScreenTest`; `journey.spec.ts`: a noite inteira | passou |
| 36 | `TickTest`: falta automática ou manual; `ReservationsScreenTest`: faltas do contato | passou |
| 37 | `TickTest`, `ShiftBoardTest`, `FloorViewTest`; `shift.spec.ts`: conflito e mudança de mesa | passou |
| 38 | `ClosureTest`; `ManagerScreensTest`: bloqueia e lista as reservas | passou |
| 39 | `NoticeTest`: 1, 5, 15 e 60 min, reenvio; `ReservationRaceTest`: um envio só com muitos processos; `ManagerScreensTest`: texto escapado | passou |
| 40 | `FloorViewTest` e `ShiftBoardTest`: aviso só depois de 3 min | passou |
| 41 | `ManagerScreensTest`: acerto com o número de casos; `ShiftBoardTest`; prints do relatório vazio e cheio | passou |
| 42 | `StaffAccessTest`; `ManagerScreensTest`: recepção recebe 403 em bloqueios e ajustes, e tela aberta perde o acesso com o papel; `waitlist.spec.ts` | passou |
| 43 | `ReservationServiceTest`: só hash e cifra; `WaitlistScreenTest` e `BookingScreenTest`: 404 igual, limite, sem busca e sem `Referer` | passou |
| 44 | `PruneTest`; `ReservationServiceTest` e `NoticeTest`: nada pessoal no log nem no aviso | passou |
| 45 | `ScreensTest`: nada inline sem nonce; todo teste de navegador cai com violação de CSP ou erro no console | passou |
| 46 | `layout.spec.ts` em todas as telas do produto; `ScreenCoverageTest` cobra a lista. As páginas de `site/` são da etapa 5 | passou para o produto; `site/` na etapa 5 |
| 47 | `layout.spec.ts`, `floor.spec.ts` (Tab, setas, foco devolvido); prints em `docs/evidencias/design/` | passou |
| 48 | prints da fila, do salão, do relatório, dos bloqueios e dos ajustes comparados com a ficha | conferido por quem fez; falta o olhar de outra pessoa |

`ScreenCoverageTest` foi conferido uma vez ao contrário: com `/painel/ajustes` fora de `e2e/support/screens.ts`, ele falhou apontando `painel/ajustes`. A lista voltou ao normal e ele passa.

## Fila com 200 clientes

Medido uma vez neste Mac, com SQLite e o servidor de desenvolvimento do PHP com 4 processos. 200 grupos esperando, cada página consultando a cada 10 s: 600 pedidos em 30 s, todos com resposta 200.

| Medida | Tempo |
|---|---|
| mediana | 15 ms |
| 95% dos pedidos | até 18 ms |
| mais lento | 68 ms |
| calcular as faixas sem cache | 115 ms |
| ler as faixas do cache | 3 ms |

Não é medida de produção: outro servidor e outro banco dão outros números.

## O que os navegadores acharam

As telas das etapas 3 e 4 só rodaram num navegador nesta etapa. Runs 51908540379 e 51910462670 falharam; o que era defeito do produto foi corrigido:

| Defeito | Correção | Teste que falhava |
|---|---|---|
| fechar a ficha da mesa perdia o foco do teclado | a referência da planta é guardada antes de a ficha sair | `floor.spec.ts` |
| o nome falado das mesas e de alguns botões não continha o texto visível | o texto visível vem primeiro no nome | `layout.spec.ts` |
| avisos do salão rolavam sem alcance do teclado no celular, e a planta vazia do editor também | a área entra na ordem do Tab | `layout.spec.ts` |
| horários apagados demais durante a procura (contraste 4,18) | opacidade de 60% para 70% | `layout.spec.ts` |
| o painel quebrava com chamada vencida sem mesa de apoio | só entra na lista quem tem a mesa | `DoorQueueTest`: chamada vencida sem reserva |
| o código QR do grupo abria fora da área visível | a tela rola até ele | `waitlist.spec.ts`, agora com `toBeInViewport` |
| "Casa Lamparim" partia em "Lampari/m" no menu largo | letra menor só ali | visto no print |

Também havia erro nos testes: a altura do título era medida pela fonte e não pela letra; dois botões e um título casavam com mais de um elemento; um teste dependia da ordem das chaves do JSON, que o MySQL muda.

Nos testes que falham, o WebKit acusa ainda um estilo inline. Ele vem do print que o Playwright tira na falha: aparece uma vez em cada teste que falhou e em nenhum que passou.

## Não testado

- **Celular físico.** Toque, câmera e leitor de tela de um aparelho de verdade. O QR foi lido uma vez pelo leitor do macOS, a partir do desenho que a página usa.
- **E-mail real.** Nenhum aviso saiu por um servidor de e-mail de verdade.
- **Estimativa com dados de uma casa real.** As noites do teste são simuladas.
