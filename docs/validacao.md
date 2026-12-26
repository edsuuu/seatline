# Validação

Os 50 critérios de `docs/objetivo.md`, com o que prova cada um. Conferido em 26/12/2026, na branch `work/build`, commit `ca7cab3`; depois dele só mudaram `docs/` e o teste `e2e/site.spec.ts`. A `main` (`8294c1d`) passou nos nove jobs do CI, execução [51934431709](https://github.com/edsuuu/seatline/actions/runs/51934431709). Resultado: 50 passam, nenhum bloqueia. O que não foi testado está escrito na linha do critério e no fim da página. O laudo está em `docs/revisao.md`.

O roteiro para marcar à mão está em `docs/test-checklist.html`.

## Comandos e saídas

| Comando | Saída |
|---|---|
| `composer check` (SQLite) | pint sem diferença, phpstan `No errors`, `Tests: 238 passed (2071 assertions)` |
| `composer race` (SQLite) | `Tests: 26 passed (160 assertions)` |
| `composer check:pg` (PostgreSQL local, por `seatline:with-postgres`) | `Tests: 1 skipped, 220 passed (1967 assertions)`, não repetido depois dos ajustes; o resultado de agora é o do CI |
| `composer race:pg` (PostgreSQL local) | `Tests: 26 passed (162 assertions)`, não repetido depois dos ajustes |
| `npm run build` | css 35,92 kB, js 5,18 kB |
| `php artisan seatline:verify-install` | `/reservar: 200, com "Casa Lamparim".` `/painel: 200, com "Entrar".` `Instalação conferida. Nenhum processo nem pasta sobrou.` |
| `php artisan seatline:wait-benchmark` | as três noites passaram: tabela abaixo |
| `php artisan seatline:record-night` | 28 horários gravados; rodar de novo deu o mesmo arquivo |
| `php artisan seatline:verify-release` | 7 conferências, todas `passou` |
| CI, run 51930813403 | verde nos nove jobs. SQLite `238 passed`, PostgreSQL 18 e MySQL 8.4 `1 skipped, 237 passed`, corrida `26 passed` nos três; Chromium `173 passed`, Firefox e WebKit `172 passed, 1 skipped`; prints e vídeo `130 passed`; `audit` sem aviso de segurança |

O teste pulado no PostgreSQL e no MySQL usa uma visão que só o SQLite recusa gravar; ele roda no SQLite. No Firefox e no WebKit o pulado é o arrastar com o dedo, que o Playwright só simula no Chromium.

| Noite simulada | Esperas | Dentro da faixa | Acima do teto | Número único em ±5 min |
|---|---|---|---|---|
| no ritmo do histórico | 1147 | 76% (mínimo 75%) | 16% (máximo 20%) | 10% |
| 15% mais lenta | 1111 | 73% (mínimo 65%) | 20% | 6% |
| 15% mais rápida | 1057 | 78% (mínimo 65%) | 10% | 8% |

## Critérios

Nome de arquivo sem pasta é teste do Pest em `tests/`; `*.spec.ts` é teste de navegador em `e2e/`, que só roda no CI.

| # | O que prova | Comando ou run | Saída | Data | Estado |
|---|---|---|---|---|---|
| 1 | `seatline:verify-install`: cópia limpa, `composer setup`, `composer dev` | `php artisan seatline:verify-install` | `/reservar: 200`, `/painel: 200` | 26/12/2026 | passou |
| 2 | `InstallTest`: casa inventada; recusa em produção | `composer check` | 238 testes | 26/12/2026 | passou |
| 3 | `InstallTest`: casa e gerente em produção sem mostrar a senha; outros acessos. `BookingScreenTest`: abre sem casa e sem turnos. Seção "Instalar" do README seguida numa cópia limpa em produção, com SQLite e a senha oculta | `composer check` | 238 testes | 26/12/2026 | passou |
| 4 | `AvailabilityTest` (lotado, fora do turno, passado, antecedência, bloqueio); `BookingScreenTest`: diz por escrito que não há mesa | `composer check` | 238 testes | 26/12/2026 | passou |
| 5 | `BookingScreenTest`: reserva e leva à página; `NoticeTest`: confirmação depois de gravar. Entrega provada com o correio de teste, não com um servidor real | `composer check` | 238 testes | 26/12/2026 | passou; não testado com e-mail real |
| 6 | `ReservationLifecycleTest` e `BookingScreenTest`: cancela até o prazo, o horário volta, depois mostra o telefone; `booking.spec.ts` | `composer check`; run 51930813403 | 238 testes; três navegadores e prints verdes | 26/12/2026 | passou |
| 7 | `BookingScreenTest`; `ReservationServiceTest`: tamanho de grupo | `composer check` | 238 testes | 26/12/2026 | passou |
| 8 | `BookingScreenTest`: envio adulterado; `ReservationServiceTest`: recusa e não grava | `composer check` | 238 testes | 26/12/2026 | passou |
| 9 | `BookingScreenTest`: envio repetido; `BookingRaceTest`: 40 envios com a mesma chave | `composer race`; `composer check` | 26 testes; 238 testes | 26/12/2026 | passou |
| 10 | `LimitsTest`; `ReservationRaceTest`: dois pedidos chegam ao limite | `composer race`; `composer check` | 26 testes; 238 testes | 26/12/2026 | passou |
| 11 | `composer race`: mesma mesa, horários cruzados, 40 pedidos em 6 mesas, junções; processo que morre no meio | `composer race` | 26 testes | 26/12/2026 | passou |
| 12 | `BookingRaceTest`: sem a chave única, consultar e depois gravar deixa passar | `composer race` | 26 testes | 26/12/2026 | passou |
| 13 | `ReservationServiceTest`: jantar que vira o dia, e o grupo atrasado que senta depois do fechamento; `ShiftBoardTest`: 00:40 com o turno aberto, 01:05 com o turno fechado e 01:40 com o tempo vencido | `composer check` | 238 testes | 26/12/2026 | passou |
| 14 | `ClockChangeTest`: os dois 01:15 e a sobreposição real | `composer check` | 238 testes | 26/12/2026 | passou |
| 15 | `ClockChangeTest`: hora que não existe, em Nova York e Lisboa | `composer check` | 238 testes | 26/12/2026 | passou |
| 16 | `BookingRaceTest` nos três fusos; no CI, a suíte inteira com `TZ` em São Paulo e em Auckland | `composer race`; run 51930813403 | 26 testes; mesmo resultado nos três fusos | 26/12/2026 | passou |
| 17 | `CallRaceTest`; `ReservationRaceTest`: mover, sentar sem reserva; `FloorViewTest`: mensagem da mesa tomada | `composer race`; `composer check` | 26 testes; 238 testes | 26/12/2026 | passou |
| 18 | `ReservationLifecycleTest` e `FloorViewTest`: mesa ainda ocupada, e liberar pela tela depois do fechamento e na noite seguinte; `BookingRaceTest`: nunca dois grupos | `composer race`; `composer check` | 26 testes; 238 testes | 26/12/2026 | passou |
| 19 | `ReservationRaceTest`: nenhum quarto solto; `ReservationLifecycleTest`: mesma mesa e junção que inclui a atual | `composer race`; `composer check` | 26 testes; 238 testes | 26/12/2026 | passou |
| 20 | tabela de comandos acima; MySQL e os três navegadores no CI | comandos do quadro acima; run 51930813403 | três bancos e três navegadores verdes | 26/12/2026 | passou |
| 21 | `FloorEditorTest`; `floor.spec.ts`: mouse e teclado nos três navegadores, dedo só no Chromium | `composer check`; run 51930813403 | 238 testes; três navegadores e prints verdes | 26/12/2026 | passou; não testado em celular físico |
| 22 | `FloorEditorTest`: junção; `AvailabilityTest`: mesa única antes de junção; `ReservationLifecycleTest`: grupo de sete | `composer check` | 238 testes | 26/12/2026 | passou |
| 23 | `FloorEditorTest`: lista as reservas antes de tirar de uso; `ReservationLifecycleTest`: junção fora de uso | `composer check` | 238 testes | 26/12/2026 | passou |
| 24 | `FloorViewTest`: nome com o estado, junção ligada, qualquer hora; `ShiftBoardTest`: a mesa segue ocupada ou virando quando o dia de serviço vira; `floor.spec.ts`: relógio da noite; prints | `composer check`; run 51930813403 | 238 testes; três navegadores e prints verdes | 26/12/2026 | passou |
| 25 | `WaitlistScreenTest`; `DoorQueueTest`: inclui grupo e mostra o código; `waitlist.spec.ts` | `composer check`; run 51930813403 | 238 testes; três navegadores e prints verdes | 26/12/2026 | passou; não testado em celular físico |
| 26 | `waitlist.spec.ts`: maior texto em 320 px, atualização sozinha, sem JavaScript com estado e botão | run 51930813403 | três navegadores e prints verdes | 26/12/2026 | passou; não testado em celular físico |
| 27 | `WaitEstimatorTest`; `WaitQuoteTest`: estimativa inicial até a trigésima permanência | `composer check` | 238 testes | 26/12/2026 | passou |
| 28 | `seatline:wait-benchmark`; `WaitQuoteTest`: noites simuladas | `php artisan seatline:wait-benchmark`; `composer check` | 76%, 73% e 78%; 238 testes | 26/12/2026 | passou |
| 29 | `WaitQuoteTest`: quantas esperas caíram na faixa | `composer check` | 238 testes | 26/12/2026 | passou |
| 30 | `WaitlistTest`: ninguém volta na fila; `WaitlistScreenTest`: explica o grupo menor | `composer check` | 238 testes | 26/12/2026 | passou |
| 31 | `WaitlistTest`, `WaitlistScreenTest`; `journey.spec.ts`: a página do cliente muda sozinha | `composer check`; run 51930813403 | 238 testes; três navegadores e prints verdes | 26/12/2026 | passou |
| 32 | `WaitlistTest`: devolve a mesa em todas as saídas, e a tolerância é a da chamada; `DoorQueueTest`: sugere o próximo, e a chamada feita antes do fechamento continua valendo depois | `composer check` | 238 testes | 26/12/2026 | passou |
| 33 | `WaitlistScreenTest`: sai pelo link; `WaitlistTest` | `composer check` | 238 testes | 26/12/2026 | passou |
| 34 | `WaitlistScreenTest` e `WaitlistTest`: 40 grupos do mesmo endereço em uma hora, cada um lendo a sua página | `composer check` | 238 testes | 26/12/2026 | passou |
| 35 | `FloorViewTest`; `ReservationsScreenTest`: o dia anterior leva à mesa ainda em uso, e a reserva de outro dia muda de mesa e de tamanho; `shift.spec.ts`: a mesma mudança só com o teclado; `journey.spec.ts`: a noite inteira | `composer check`; run 51930813403 | 238 testes; três navegadores e prints verdes | 26/12/2026 | passou |
| 36 | `TickTest`: falta automática ou manual, e a automática espera sair o grupo que ocupa a mesa; `ReservationsScreenTest`: faltas do contato | `composer check` | 238 testes | 26/12/2026 | passou |
| 37 | `TickTest`, `FloorViewTest`; `ShiftBoardTest`: mesa esquecida aberta avisa a reserva da noite seguinte, libera e senta o próximo; `shift.spec.ts`: conflito e mudança de mesa | `composer check`; run 51930813403 | 238 testes; três navegadores e prints verdes | 26/12/2026 | passou |
| 38 | `ClosureTest`; `ManagerScreensTest`: bloqueia e lista as reservas | `composer check` | 238 testes | 26/12/2026 | passou |
| 39 | `NoticeTest`: 1, 5, 15 e 60 min, reenvio; `ReservationRaceTest`: um envio só com muitos processos; `ManagerScreensTest`: texto escapado | `composer race`; `composer check` | 26 testes; 238 testes | 26/12/2026 | passou; não testado com e-mail real |
| 40 | `FloorViewTest` e `ShiftBoardTest`: aviso só depois de 3 min | `composer check` | 238 testes | 26/12/2026 | passou |
| 41 | `ManagerScreensTest`: acerto com o número de casos; `ShiftBoardTest`; prints do relatório vazio e cheio | `composer check`; run 51930813403 | 238 testes; três navegadores e prints verdes | 26/12/2026 | passou |
| 42 | `StaffAccessTest`: papéis, e a senha nova encerra as sessões na página e na chamada do Livewire; `ManagerScreensTest`: recepção recebe 403 em bloqueios e ajustes, e tela aberta perde o acesso com o papel; `waitlist.spec.ts` | `composer check`; run 51930813403 | 238 testes; três navegadores e prints verdes | 26/12/2026 | passou |
| 43 | `ReservationServiceTest`: só hash e cifra; `WaitlistScreenTest` e `BookingScreenTest`: 404 igual, limite, sem busca e sem `Referer` | `composer check` | 238 testes | 26/12/2026 | passou |
| 44 | `PruneTest`; `ReservationServiceTest` e `NoticeTest`: nada pessoal no log nem no aviso | `composer check` | 238 testes | 26/12/2026 | passou |
| 45 | `ScreensTest`: nada inline sem nonce; todo teste de navegador cai com violação de CSP ou erro no console | `composer check`; run 51930813403 | 238 testes; três navegadores e prints verdes | 26/12/2026 | passou |
| 46 | `layout.spec.ts` em todas as telas do produto, `site.spec.ts` na página, de 320 a 1920 px, nos dois temas, com e sem movimento; `ScreenCoverageTest` cobra a lista de telas | `composer check`; run 51930813403 | 238 testes; três navegadores e prints verdes | 26/12/2026 | passou |
| 47 | `layout.spec.ts`, `floor.spec.ts` (Tab, setas, foco devolvido, aviso numa linha e duas fileiras de mesas em 320 e 375 px); 61 estados fotografados no CI; 24 deles em `docs/evidencias/design/` | run 51930813403 | três navegadores e prints verdes | 26/12/2026 | passou |
| 48 | telas dos três painéis e da página ao lado da ficha: `docs/revisao.md` | run 51930813403 | três navegadores e prints verdes | 26/12/2026 | passou |
| 49 | `site.spec.ts`: arrastar, teclado, gaveta, sem JavaScript, aberta como arquivo, nenhum pedido a outro domínio; `SitePageTest`: a página mostra a noite gravada; `DemoClockTest`; prints em `docs/evidencias/site/` | `composer check`; run 51930813403 | 238 testes; três navegadores e prints verdes | 26/12/2026 | passou |
| 50 | `seatline:verify-release`: comunidade e licença, workflows, dado pessoal nos arquivos e no histórico, ferramentas soltas, domínios, mídia | `php artisan seatline:verify-release` | 7 de 7 conferências | 26/12/2026 | passou |

`ScreenCoverageTest` foi conferido uma vez ao contrário: com `/painel/ajustes` fora de `e2e/support/screens.ts`, ele falhou apontando `painel/ajustes`. A lista voltou ao normal e ele passa.

## Depois da revisão de fora

A revisão de 26/12/2026 mostrou que os critérios 13, 18, 24, 35 e 37 estavam dados como "passou" sem prova depois do fechamento: a mesa com grupo sentado sumia do salão quando o dia de serviço virava, e nenhuma tela a liberava. Corrigido, com sete testes novos (um deles com dois horários contado duas vezes); os sete falham sem a correção.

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

Runs 51908540379, 51910462670, 51915241757, 51916590678, 51918556533, 51919095990, 51925432991 e 51929570406 falharam; o que era defeito do produto ou da página foi corrigido:

| Defeito | Correção | Teste que falhava |
|---|---|---|
| fechar a ficha da mesa perdia o foco do teclado | a referência da planta é guardada antes de a ficha sair | `floor.spec.ts` |
| o nome falado das mesas e de alguns botões não continha o texto visível | o texto visível vem primeiro no nome | `layout.spec.ts` |
| avisos do salão rolavam sem alcance do teclado no celular, e a planta vazia do editor também | a área entra na ordem do Tab | `layout.spec.ts` |
| horários apagados demais durante a procura (contraste 4,18) | opacidade de 60% para 70% | `layout.spec.ts` |
| o painel quebrava com chamada vencida sem mesa de apoio | só entra na lista quem tem a mesa | `DoorQueueTest`: chamada vencida sem reserva |
| o código QR do grupo abria fora da área visível | a tela rola até ele | `waitlist.spec.ts`, agora com `toBeInViewport` |
| "Casa Lamparim" partia em "Lampari/m" no menu largo | letra menor só ali | visto no print |
| nome longo partia no meio da palavra em Reservas, em 768 e em 320 px | tabela larga só a partir de 1024 px e colunas mais justas no celular | visto no print; `layout.spec.ts` agora reprova palavra partida |
| "Voltar para a porta" quebrava em três linhas no celular | "Voltar" na tela, o nome inteiro para o leitor de tela | visto no print |
| com aviso e ficha aberta, a segunda fileira da planta saía cortada em 320 e 375 px | planta mais alta e relógio mais baixo no celular | `floor.spec.ts` |
| o 4 da Bodoni parecia 1 em letra pequena | tamanho óptico de texto fixo | visto no print; `SitePageTest` proíbe o atalho `font` |

Também havia erro nos testes: o cancelamento de consulta do Livewire, já tolerado no Firefox, chega com outro texto no WebKit (run 51925432991); a altura do título era medida pela fonte e não pela letra; dois botões e um título casavam com mais de um elemento; um teste dependia da ordem das chaves do JSON, que o MySQL muda.

Nos testes que falham, o WebKit acusa ainda um estilo inline. Ele vem do print que o Playwright tira na falha: aparece uma vez em cada teste que falhou e em nenhum que passou.

No run 51929570406 o Firefox também estourou o tempo em `site.spec.ts`, "nenhum pedido sai para outro domínio", esperando a rede parar. Passou no run seguinte sem mudança na página nem no teste. Depois o teste deixou de esperar a rede parar, porque no Firefox o vídeo pode seguir baixando (`7be408a`, `5d2de18`), e o Firefox passou na execução [51934431709](https://github.com/edsuuu/seatline/actions/runs/51934431709). A falha era intermitente: uma execução verde não prova que ela acabou.

## Não testado

- **Troca de senha num navegador.** Provada por pedidos HTTP e por chamadas do Livewire no Pest, não com uma tela aberta.
- **WhatsApp e SMS.** Estão fora da v1 e dependem de conta e credencial do dono.
- **Página publicada, num navegador.** O `pages.yml` passou na execução [51934431728](https://github.com/edsuuu/seatline/actions/runs/51934431728), e o endereço responde 200 com o mesmo HTML da `main`. A suíte abre a página pelos arquivos do repositório, não pelo endereço público.
- **Celular físico.** Toque, câmera e leitor de tela de um aparelho de verdade. O QR foi lido uma vez pelo leitor do macOS, a partir do desenho que a página usa.
- **E-mail real.** Nenhum aviso saiu por um servidor de e-mail de verdade.
- **Estimativa com dados de uma casa real.** As noites do teste são simuladas.
