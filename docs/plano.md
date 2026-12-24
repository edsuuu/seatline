# seatline: plano de implementação

> Para quem executa: tarefa por tarefa, com teste primeiro. Leia antes `../programa/pedidos/seatline.md` (pedido do dono, vale mais que este plano), `../programa/OBJETIVO.md` (regras comuns), a ficha `seatline` de `../programa/DESIGN.md` (desenho), `docs/objetivo.md` e `docs/arquitetura.md`. Este plano não repete o que está lá.

**Objetivo:** o restaurante recebe reservas por link e organiza a fila da porta, com a planta do salão como centro do turno, sem nunca entregar a mesma mesa a dois grupos e com espera informada em faixa honesta.

**Stack:** PHP 8.4, Laravel 13.49.0, Livewire 4.4.13 (componentes de classe, `csp_safe`), bacon/bacon-qr-code 3.1.1, Tailwind 4.3.5, Vite 8.4.5, laravel-vite-plugin 3.2.2, SQLite 3.54 no desenvolvimento. Prova local em PostgreSQL 18.7 (binários do `embedded-postgres` 18.7.0-beta.19, chamados por `seatline:with-postgres`). CI com PostgreSQL 18 e MySQL 8.4. Teste: Pest 5.5.0, Larastan 3.16.0, Pint 1.33.0, `@playwright/test` 1.66.1 e `@axe-core/playwright` 4.14.1. Fonte Bodoni Moda (`@fontsource-variable/bodoni-moda` 5.3.1, OFL) e ícones `lucide-static` 1.96.0 (ISC).

**Skills:** `ponytail`, `clean-code`, `clean-architecture`, `system-design`, `style-edsu` (ler o bloco de cada coisa que tocar), `laravel-best-practices`. Nas telas e na página, `front-end-design-system`.

## Fluxo

T1 fio completo → (T2 identidade e planta ∥ T3 regras da reserva e do turno) → (T4 fila e estimativa ∥ T5 telas do turno) → T6 telas da fila, relatório e ajustes → (T7 testes de ponta a ponta ∥ T8 repositório, página e CI) → T9 QA

Resultado esperado: os 50 critérios de `docs/objetivo.md` com comando e saída em `docs/validacao.md`, e `site/` com prints e vídeo do produto rodando. O que só o CI prova fica escrito como "pendente do CI" até a publicação.

## Cenários que o pedido não cita e o plano cobre

- Duas recepções mexendo na mesma mesa no mesmo instante (chamar, sentar, mover). T3 e T4.
- Grupo que fica além do previsto e ainda está sentado quando a reserva seguinte chega. T1, T3 e T5.
- A recepção move a reserva enquanto o cliente cancela pelo link. T3.
- Cliente que chega cedo, grupo que muda de tamanho na mesma mesa, reserva enviada duas vezes ou no mesmo instante. T1 e T3.
- Cliente chamado que desiste, é tirado ou tem a chamada desfeita. T4.
- Reserva de grupo grande feita por telefone. T3 e T5.
- Mesa ou junção desativada, ou bloqueio criado, com reservas já feitas. T3, T5 e T6.
- E-mail fora do ar, dois processos entregando o mesmo aviso e agendador parado. T3 e T5.
- Casa nova, sem histórico para estimar a espera; noite mais lenta que o costume. T4.
- Casa recém-instalada em produção, sem mesas nem turnos. T1.
- Sexta à noite com a fila inteira no Wi-Fi da casa. T4 e T6.
- Turno que atravessa a meia-noite e a noite da mudança de relógio, com o servidor em outro fuso. T1 e T3.
- Um contato tentando ocupar a casa inteira pelo link. T3.

## Regras globais

- **Código em inglês, uma linguagem.** Pastas, arquivos, classes, funções, variáveis, testes, scripts do Composer e do npm, comandos, chaves de configuração, variáveis de ambiente, jobs do CI e texto de log em inglês. Em português: o que aparece na tela, as rotas públicas, o conteúdo dos documentos e os comentários. O projeto é PHP: ferramenta é comando Artisan. TypeScript só dentro do Playwright (testes, prints e vídeo). Nada de `.mjs`, Python ou shell no repositório. A revisão reprova nome em português no código e ferramenta em outra linguagem.
- **Desenho.** Vale a ficha `seatline` de `../programa/DESIGN.md`, com os acréscimos da seção "Desenho" de `docs/arquitetura.md`. Ninguém inventa cor, fonte, medida ou composição. Dúvida ou falta na ficha: registrar em `docs/decisions/T<n>.md` e avisar no relatório da tarefa.
- **Temperatura do Mac.** Suíte completa de navegador não roda aqui: é do CI. Neste Mac, um arquivo de teste de página por vez, com `--project=local --workers=1` (o script `npm run e2e:one`). Durante o trabalho, só os testes do que mudou; `composer check` inteiro uma vez, no fim da tarefa. Cada comando pesado é uma prova separada, nunca encadeada com `&&`, e nenhum segura a vaga por mais de uns 10 minutos: o que for longo é dividido. Sem laço de repetição de teste.
- Três prefixos, usados nas provas. Servidor não usa `vez`.
  - `PESADO` = `CARGO_BUILD_JOBS=2 GOMAXPROCS=2 python3 ../programa/bin/vez pesado 3`: `composer install`, `composer check`, `composer check:pg`, `composer race`, `composer race:pg`, `npm ci`, o benchmark, `seatline:verify-install`.
  - `SALAO` = `python3 ../programa/bin/vez seatline 1 python3 ../programa/bin/vez pesado 3`: `npm run build` e `npm run e2e:one`. Uma vaga só para o projeto, porque escrevem em `public/build` e sobem servidor.
  - `TELA` = `python3 ../programa/bin/vez seatline 1 python3 ../programa/bin/vez tela 1`: `npm run shots` (prints e vídeo), sempre com o Chrome sem janela e perfil próprio em pasta temporária. Captura só a página do produto.
- Scripts do npm: `build`; `e2e` (a matriz inteira, só no CI); `e2e:one` (`playwright test --project=local --workers=1`); `shots` (`playwright test --project=media --workers=1`).
- Portas só as de `docs/arquitetura.md` (4370 a 4379), em `127.0.0.1`. O teste de navegador lê `E2E_PORT` (4372 por padrão), cria o SQLite numa pasta de `mktemp` a cada execução e não reaproveita servidor (`reuseExistingServer: false`). Quem sobe servidor, PostgreSQL ou navegador encerra pelo PID, em `finally`, mesmo quando o teste falha, e confere no fim.
- Temporários só em `mktemp -d /private/tmp/seatline-XXXXXX`. Apagar só pelo caminho escrito por extenso, ou por variável que saiu de `mktemp -d` no mesmo código.
- Nenhuma dependência além da stack. A T1 instala todas, com versão exata; `composer.lock` e `package-lock.json` versionados. As outras tarefas não mexem neles.
- As nove regras de escrita de `docs/arquitetura.md` valem em todo caminho de código. `table_slots` só é escrita por `TableHoldService`. Estado de reserva e de fila só muda por `UPDATE` condicional. `lockForUpdate()` não vale como garantia.
- Tempo é inteiro em UTC. Nenhuma coluna e nenhuma comparação com data e hora local. `Domain` não lê relógio: recebe o instante.
- Teste de corrida não usa `RefreshDatabase` nem `:memory:`: banco em arquivo ou PostgreSQL, com `migrate:fresh`.
- As migrações deste projeto novo estão autorizadas pelo dono. Tabela ou coluna fora de `docs/arquitetura.md`: registre o motivo antes de criar.
- Estilo `style-edsu`: `declare(strict_types=1)`, classes `final`, retorno cedo, sem abreviação, `Log::channel('seatline')` com mensagem fixa em inglês, escrita em `try/catch`, conjunto em `DB::transaction()`, rota de tela com `Route::view()` e Blade intermediária, `mount()` primeiro e `render()` por último, sem `@php` na Blade, classe condicional com `@class`, cor e classe nunca saem do PHP.
- Testes rodam com `.env.testing`. Dado pessoal é sempre gerado; nenhum e-mail, nome ou caminho do dono em arquivo, print, vídeo ou commit. Caminho sempre relativo.
- Decisão tomada durante a tarefa vai em `docs/decisions/T<n>.md`, um arquivo por tarefa.
- Commits locais, pequenos, uma linha (`feat: ...`, `fix: ...`), só com os seus arquivos (`git commit -- <arquivos>`), sem coautoria de IA, sem push.
- Simplificação consciente leva comentário `ponytail:` com o teto e a saída.
- O que não foi executado é escrito como não testado; o que só o CI executa, como "pendente do CI".
- Quem entrega tela põe a tela em `e2e/support/screens.ts`, com todos os estados, roda `e2e/layout.spec.ts` só para ela, tira os prints com `npm run shots`, olha as imagens em 375, 768 e 1440 px nos dois temas (e em 320 e 1920 px a tela principal de cada área), corrige e guarda em `docs/evidencias/design/`.

## Quem mexe em quê nas tarefas paralelas

| Par | Uma | Outra |
|---|---|---|
| T2 ∥ T3 | T2: `resources/**` menos `resources/views/mail/**`, `public/**`, `app/Livewire/**`, `app/Http/**`, `app/Services/Floor/**`, `routes/web.php`, `routes/staff.php`, `e2e/{booking,floor,layout}.spec.ts`, `e2e/support/**`, `e2e/media/screenshots.spec.ts`, `tests/Feature/{Floor,Screens}/**`, `docs/evidencias/design/**`. Teste de navegador na porta 4372 | T3: `app/Domain/**`, `app/Services/{Booking,Notices,Shift}/**`, `app/Console/**`, `app/Mail/**`, `app/Models/**`, `app/Providers/**`, `database/**`, `config/**`, `routes/console.php`, `resources/views/mail/**`, os scripts `check:pg` e `race:pg` do `composer.json`, `tests/{Unit,Race}/**`, `tests/Feature/{Booking,Shift,Notices,Closures,Privacy}/**`. PostgreSQL na porta 4371. Não roda build nem teste de navegador |
| T4 ∥ T5 | T4: `app/Domain/{WaitEstimator,WaitlistStatus}.php`, `app/Services/Waitlist/**`, `app/Console/{WaitBenchmarkCommand,TickCommand,PruneCommand}.php`, `app/Mail/Waitlist*.php`, `resources/views/mail/waitlist/**`, `app/Models/WaitlistEntry.php`, `app/Providers/**`, `config/seatline.php`, migração, fábrica e semeador da fila, `tests/Unit/Domain/WaitEstimatorTest.php`, `tests/Feature/Waitlist/**`, `tests/Race/Call*`, `docs/prototype/**`. Não roda build nem teste de navegador | T5: `app/Livewire/{Staff,Booking}/**` e as views delas, `app/Services/{Floor,Shift}/**`, `resources/js/**`, `resources/views/**` menos `mail`, `routes/web.php`, `routes/staff.php`, `e2e/{shift,booking}.spec.ts`, `e2e/support/screens.ts`, `e2e/media/screenshots.spec.ts`, `tests/Feature/{Staff,Screens}/**`, `docs/evidencias/design/**`. Teste de navegador na porta 4372 |
| T7 ∥ T8 | T7: `tests/**`, `e2e/**` menos `e2e/site.spec.ts` e `e2e/media/video.spec.ts`, `playwright.config.ts`, `app/Console/Dev/VerifyInstallCommand.php`, `docs/test-checklist.html`, `docs/validacao.md`, e correções em `app/**` e `resources/**` fora dos arquivos da T8. Porta 4372 | T8: `site/**`, `README.md`, `README.en.md`, `LICENSE`, arquivos de comunidade, `.github/**`, `docs/first-issues.md`, `docs/owner-steps.md`, `app/Console/Dev/{RecordNightCommand,VerifyReleaseCommand}.php`, o relógio de demonstração (`SEATLINE_DEMO_START`), `e2e/site.spec.ts`, `e2e/media/video.spec.ts`. Portas 4373 (produto) e 4374 (página) |

`resources/css/app.css` (tokens) e `resources/views/components/ui/**` ficam congelados depois da T2: faltou componente, crie no espaço da sua tarefa e registre. A T3 mantém as assinaturas públicas que as telas da T1 já chamam (`book`, `seat`, `release`); parâmetro novo entra opcional. Em tarefa paralela, falha de estilo, análise ou teste em arquivo da outra não é sua: confira com `git status` e rode a prova de novo no fim.

## Cada critério tem dono

"Regra" é a tarefa que escreve o serviço e o teste dele; "tela" é a que entrega a tela e o teste de página. Traço quer dizer que não há essa parte.

| Critério | Regra | Tela |
|---|---|---|
| 1 instalar o exemplo | T1 | T7 (`verify-install`) |
| 2 exemplo fictício | T1 | — |
| 3 instalar em produção | T1 | T2 (`/reservar` sem casa aberta) |
| 4 horários livres | T1, T3 | T2 |
| 5 confirmar | T1, T3 (aviso) | T2 |
| 6 cancelar pelo link | T3 | T5 |
| 7 grupo acima do máximo | T3 | T2 |
| 8 envio direto ao servidor | T1, T3 | — |
| 9 envio repetido | T1 | T2 |
| 10 limites | T3 | T5 |
| 11 e 12 chave única e contraprova | T1, T3 (junção) | — |
| 13 virada do dia | T1 | T2 (salão à 00:40) |
| 14 e 15 mudança de relógio | T3 | T5 (rótulo dos dois "01:15") |
| 16 fuso do processo | T1, T3 | — |
| 17 mesma chave em chamar, sentar e mover | T3, T4 (chamar) | T5 (mensagem) |
| 18 nunca dois sentados | T1 (sentar), T3, T4 (chamar) | T5 (mensagem) |
| 19 nenhum quarto solto | T3 | — |
| 20 bancos | T1 (SQLite), T3 (PostgreSQL), T8 (CI) | — |
| 21 editor | T2 | T2 |
| 22 junção | T3 | T5 |
| 23 desativar com reservas | T5 | T5 |
| 24 estados na planta | T3 (dados) | T2 (livre, reservada, ocupada, relógio), T5 (virando, atrasada, fora de uso, conflito, juntas), T6 (chamada) |
| 25 entrar na fila | T4 | T6 |
| 26 página do cliente | T4 | T6 |
| 27 faixa | T4 | T6 |
| 28 benchmark | T4 | — |
| 29 acerto guardado | T4 | T6 |
| 30 posição | T4 | T6 |
| 31 chamar | T4 | T6 |
| 32 saída da chamada | T4 | T6 |
| 33 sair da fila | T4 | T6 |
| 34 todos no mesmo endereço | T4 | T6 |
| 35 três vistas e ações | T3 | T2 (Salão), T5 (ações, Reservas), T6 (porta, Relatório) |
| 36 atraso e faltas do contato | T3 | T5 |
| 37 permanência além do previsto | T3 | T5 |
| 38 bloqueio | T3 | T6 |
| 39 avisos | T3 | T6 |
| 40 agendador parado | T3 | T5 |
| 41 relatório | T3 (faltas, avisos), T4 (acerto) | T6 |
| 42 acesso | T1 | T2 (entrada), T5 e T6 (403) |
| 43 link secreto | T1 (reserva), T3 (limite), T4 (fila) | T2, T6 |
| 44 dados pessoais | T3, T4 (fila) | — |
| 45 CSP | T1 | todas as de tela |
| 46 matriz de telas | T1 (configuração), T2 (teste) | T2, T5, T6, T8; T7 confere a lista; T8 põe no CI |
| 47 estados, teclado, temas | — | T2, T5, T6; T7 (teclado) |
| 48 ficha de desenho | — | T2, T5, T6, T8; T9 confere |
| 49 página | — | T8 |
| 50 repositório | — | T8 |

## Tarefas

### T1: fio completo, da reserva pelo link à mesa ocupada no painel

- **Papel, modelo, effort:** dev-back, opus, high. **Depende de:** nada.
- **Arquivos:** projeto Laravel (criado numa pasta temporária e trazido para cá, preservando `docs/` e `.git`); `composer.json` com os scripts `setup`, `dev`, `check`, `race` e todas as dependências da stack; `package.json` com todas as do front e do teste, e os scripts `build`, `e2e`, `e2e:one`, `shots`; `.env.example`, `.env.testing`, `.gitignore`; `bootstrap/app.php` (`trustProxies` lendo `TRUSTED_PROXIES`, cookie `theme` fora da cifra); `config/app.php` (UTC), `config/database.php` (SQLite com WAL, `busy_timeout` e `transaction_mode` IMMEDIATE), `config/livewire.php` (classe, `csp_safe`), `config/logging.php` (canal `seatline`), `config/mail.php` (prazo de 5 s), `config/seatline.php`; migrações de `venues`, `service_periods`, `dining_tables`, `reservations`, `table_slots` e `users`, com todas as colunas de `docs/arquitetura.md` e os `CHECK` nos três bancos; `app/Domain/{SlotClock,Availability,SeatingPlan,ReservationStatus}.php` (mesa única; junção é da T3); `app/Services/Booking/{TableHoldService,ReservationService}.php` (reservar, sentar, liberar); modelos e fábricas; `app/Http/Middleware/SecurityHeaders.php`; `app/Console/{InstallCommand,UserCommand}.php`; `app/Livewire/Booking/{Form,Show}.php`, `app/Livewire/Staff/{Login,FloorView}.php` e views simples; `routes/{web,staff}.php`; relógio de teste (`SEATLINE_FAKE_NOW`); semeador da casa de exemplo (12 mesas com posição, turnos de almoço e jantar que atravessa a meia-noite, acesso de exemplo gerado e impresso); `phpunit.xml`, `phpunit.race.xml`, `pint.json`, `phpstan.neon`; `playwright.config.ts` (projetos `chromium`, `firefox`, `webkit`, `local` e `media`; larguras, temas e movimento da matriz); `tests/Unit/Domain/**`, `tests/Race/**`, `tests/Feature/{Booking,Install}/**`; `e2e/support/test.ts` (derruba o teste com violação de CSP ou erro de console) e `e2e/smoke.spec.ts`.
- **Resultado:** numa instalação limpa, a pessoa abre `/reservar`, escolhe data, pessoas e horário, confirma e cai na página da reserva; a equipe entra em `/painel`, vê a reserva, senta o grupo e libera a mesa. A reserva só existe com todos os quartos dela em `table_slots`, e a chave única impede a segunda. Sentar toma a mesa no banco e recusa a que tem grupo sentado. Envio repetido, em sequência ou no mesmo instante, devolve a mesma reserva e a mesma página. Horário inválido enviado direto ao servidor é recusado. Num banco vazio em produção, `seatline:install` cria a casa e o gerente, e as duas páginas abrem sem erro.
- **Testes que não podem faltar:** 40 processos na mesma mesa e horário; horários deslocados atravessando a meia-noite; 6 mesas e 40 pedidos de qualquer mesa; contraprova com barreira (consulta e grava, sem a chave, tem de deixar passar); 40 processos com a mesma `idempotency_key` recebem a mesma reserva; `idempotency_key` repetida em sequência devolve a mesma reserva e leva à mesma página; reserva das 23:30 no dia de serviço certo; os casos de mesa única de novo com `TZ=UTC`, `America/Sao_Paulo` e `Pacific/Auckland`; falha forçada no meio da gravação não deixa quarto solto; sentar em mesa com grupo sentado é recusado; nenhum segredo de link em claro em nenhuma tabela; `seatline:install` com `APP_ENV=production` e banco vazio, sem a senha na saída nem no log; semeador de exemplo recusado em produção.
- **Prova** (um comando por vez):
  1. `PESADO composer check`
  2. `PESADO composer race`
  3. `SALAO npm run build`
  4. `SALAO npm run e2e:one -- e2e/smoke.spec.ts`
- **Critérios:** 2, 3, 9, 11, 12, 13, 16 (mesa única), 18 (sentar), 20 (SQLite), 42 (entrada e papéis), 43 (reserva), 45, 46 (configuração), e o esqueleto de 1, 4, 5 e 8.

### T2: identidade da ficha, planta do salão e reserva pública pronta

- **Papel, modelo, effort:** dev-front, opus, high. **Depende de:** T1.
- **Antes de escrever:** ler a ficha `seatline` e a seção 3 ("o que vale para todos") de `../programa/DESIGN.md`, e comparar o esboço com as folhas de `../programa/referencias/design-24-12/`.
- **Arquivos:** `resources/css/app.css` (os seis papéis da ficha em `@theme`, nos dois temas, escuro por padrão); `public/fonts/` (Bodoni Moda WOFF2 e `OFL.txt`); `resources/views/components/{ui,icon}/**` (ícones Lucide copiados, com a licença); troca de tema (`POST /tema`, cookie `theme`, `app/Http/Controllers/ThemeController.php`); layout do painel com as três vistas no alto e o menu da casa, sem barra lateral; layout do cliente (cartão de menu); rota e views de `/design-system` (só local); `app/Livewire/Staff/FloorView.php` e a view (a planta como tela, em SVG, com os estados que a T1 já tem: livre, reservada com hora, ocupada; o relógio da noite embaixo; o cartão de menu com a mesa escolhida; o lugar da fila na porta, vazio); `app/Livewire/Staff/FloorEditor.php`, a view e `resources/js/{floor-editor,night-clock}.js` (criar mesa, forma, lugares, arrastar com mouse, toque e teclado, elementos fixos com rótulo); `app/Services/Floor/FloorService.php` (mesas e elementos); views finais de `Booking/Form`, `Booking/Show` e `Staff/Login`; `e2e/support/{screens,layout-checks}.ts`, `e2e/layout.spec.ts`, `e2e/media/screenshots.spec.ts`; `tests/Feature/{Floor,Screens}/**`; `e2e/{booking,floor}.spec.ts`.
- **Resultado:** o produto ganha a cara da ficha. O painel abre na planta do salão à noite: mesa redonda ou quadrada com contorno de latão de 1,5 px, mesa ocupada acesa (preenchida com a cor de texto, número escuro dentro), sem sombra e sem brilho difuso, cada mesa um botão com rótulo acessível e sinal além da cor. Embaixo, o relógio da noite: arrastar troca as mesas sem transição, soltar assenta em 120 ms, e as setas do teclado fazem o mesmo. No alto, as três vistas. No celular, a planta ocupa a tela e rola nos dois eixos, e o relógio fica preso embaixo. O gerente monta o salão no editor e o salão mostra o que foi salvo. A reserva pública é um cartão de menu: Bodoni Moda 600 nos títulos, texto do sistema, horários por turno e todos os estados (sem vaga, casa ainda sem reservas abertas, carregando, erro, lotou enquanto escolhia, nome longo, muitos horários, grupo acima do máximo). Os dois temas funcionam em todas as telas, com troca sem JavaScript. O contraste dos tokens é medido com o axe na tela pronta e o que mudar fica registrado, sem trocar o nome do token.
- **Prova** (um comando por vez):
  1. `PESADO composer check`
  2. `SALAO npm run build`
  3. `SALAO npm run e2e:one -- e2e/booking.spec.ts`
  4. `SALAO npm run e2e:one -- e2e/floor.spec.ts`
  5. `SALAO npm run e2e:one -- e2e/layout.spec.ts --grep <tela>`, uma tela por comando: reserva, página da reserva, entrada, salão, editor
  6. `TELA npm run shots -- --grep public` e `TELA npm run shots -- --grep floor`
  
  Mais os prints olhados um a um e guardados em `docs/evidencias/design/`: reserva, página da reserva, entrada, salão e editor em 375, 768 e 1440 px, nos dois temas; salão e reserva também em 320 e 1920 px; o salão com 12 e com 60 mesas.
- **Critérios:** 3 (tela), 4, 5, 7, 9 (tela), 13 (tela), 21, 24 (três estados e o relógio), 35 (Salão), 42 (entrada), 43 (página do link e 404); 46, 47 e 48 nessas telas.

### T3: regras completas da reserva e do turno

- **Papel, modelo, effort:** dev-back, opus, xhigh. **Depende de:** T1.
- **Arquivos:** migrações de `table_combinations`, `combination_table`, `closures` e `notices`; `app/Domain/{SlotClock,SeatingPlan,Availability}.php` (junção, bloqueio, antecedência, horizonte, máximo por link, mudança de relógio na oferta de horários); `app/Services/Booking/ReservationService.php` (cancelar, mover, mudar tamanho, chegar cedo, sentar sem reserva, não comparecimento, reserva criada pela recepção, trava da casa, limite por contato) e `TableHoldService.php` (estender permanência); `app/Services/Notices/NoticeService.php`, `app/Mail/Reservation*.php`, `resources/views/mail/**`; `app/Services/Shift/ShiftBoardService.php` (dados prontos para um instante: estado de cada mesa, chegadas, atrasadas, sentadas, conflitos, reservas presas no relógio, faltas por contato, faltas e avisos do relatório); `app/Console/{TickCommand,PruneCommand}.php` e `routes/console.php`; `app/Console/Dev/WithPostgresCommand.php` e os scripts `check:pg` e `race:pg`; limites por endereço em `app/Providers/**`; modelos e fábricas novos; semeador com uma noite cheia e 30 dias de histórico; `tests/Unit/Domain/**`, `tests/Race/**`, `tests/Feature/{Booking,Shift,Notices,Closures,Privacy}/**`.
- **Resultado:** os serviços cobrem a vida inteira da reserva, seguindo as nove regras de escrita. Junção cadastrada entra na escolha da mesa (mesa única primeiro, menor sobra) e ocupa os quartos de cada mesa dela. Cancelar e liberar devolvem a mesa na hora. Mover e mudar tamanho apagam antes de inserir e são tudo ou nada. Operação sobre reserva que mudou de estado desiste. Quem fica além do previsto segura a mesa enquanto livre, continua ocupando a mesa mesmo sem quartos, e o conflito com a reserva seguinte aparece nos dados do turno com as mesas livres para onde mover. A recepção cria reserva sem o máximo do link e sem antecedência, com a mesa que escolher. Bloqueio some da oferta e é conferido de novo dentro da trava da casa, junto com o limite por contato. Aviso nasce na mesma transação, sem texto guardado, é pego antes de ser enviado e repetido em 1, 5, 15 e 60 min. O `tick` marca não comparecimento (nunca de reserva de apoio da fila), estende permanência, entrega avisos e grava a última passada; rodar duas vezes não muda nada. `seatline:prune` anonimiza e apaga quartos antigos. Tudo passa também em PostgreSQL, neste Mac.
- **Testes que não podem faltar:**
  - Corrida: 40 processos com junções que dividem uma mesa; mover contra reservar na mesma mesa; sentar sem reserva contra reserva pelo link; duas recepções sentando grupos na mesma mesa; mover contra cancelar; estender contra liberar; mover contra não comparecimento; troca cruzada (duas recepções trocando reservas entre as mesas 4 e 5) termina com as duas trocadas; dois pedidos do mesmo contato no limite, um passa; `tick` em dois processos ao mesmo tempo; dois processos e um transporte de e-mail falso que conta: um envio.
  - Regras: grupo de 7 só com junção livre; grupo de 2 que vira 3 na mesma mesa (90 para 105 min); mover da mesa 4 para a junção 4+5; sentar B numa mesa em que A passou do tempo e ainda está sentado é recusado, também com o `tick` parado; reserva da recepção com grupo acima do máximo do link; cancelamento depois do prazo recusado; limite por contato e por endereço; só segredo errado conta no limite do link; os dois "01:15" de `America/New_York` em 01/11/2026 e a sobreposição real recusada; horários inexistentes de 14/03/2027 e de `Europe/Lisbon` em 28/03/2027; os mesmos com `TZ=UTC`, `America/Sao_Paulo` e `Pacific/Auckland`; envio de e-mail que falha não desfaz a reserva e é repetido até 5 vezes nos intervalos certos; bloqueio com reservas existentes devolve a lista; log sem nome, e-mail ou telefone; depois do prune, nome, e-mail e telefone gerados não aparecem em nenhuma tabela, e `seated_at` e `left_at` continuam.
- **Prova** (um comando por vez):
  1. `PESADO composer check`
  2. `PESADO composer race`
  3. `PESADO composer check:pg`
  4. `PESADO composer race:pg`
  
  Se os binários do PostgreSQL não rodarem direto pelo PHP, registrar em `docs/decisions/T3.md`, marcar 3 e 4 como "pendente do CI" e avisar no relatório.
- **Critérios:** as regras de 4, 5 e 7; 6, 8, 10, 14, 15, 16, 17 (mover e sentar sem reserva), 18, 19, 20 (PostgreSQL), 22 (escolha da mesa), 35 (regras), 36, 37, 38, 39, 40, 41 (faltas e avisos), 43 (limite) e 44 nas regras; 11 com junção.

### T4: fila e estimativa honesta

- **Papel, modelo, effort:** dev-back, opus, xhigh. **Depende de:** T3.
- **Arquivos:** migração, modelo, fábrica e semeador de `waitlist_entries`; `app/Domain/{WaitEstimator,WaitlistStatus}.php`; `app/Services/Waitlist/{WaitlistService,WaitQuoteService}.php` (entrar, chamar, desfazer chamada, sentar, sair, tirar, vencer chamada; faixa de todos de uma vez, com cache; faixa mostrada na entrada; acerto dos últimos 30 dias); `app/Console/WaitBenchmarkCommand.php`; o passo de vencer chamada em `TickCommand.php` e a fila em `PruneCommand.php`; limites da fila em `app/Providers/**` e `config/seatline.php`; `app/Mail/Waitlist{Joined,Called}.php` e as views; `tests/Unit/Domain/WaitEstimatorTest.php`, `tests/Feature/Waitlist/**`, `tests/Race/Call*`.
- **Antes de escrever:** ler `docs/prototype/README.md` e `docs/prototype/wait/wait.php`. O protótipo tem só mesas únicas e três tamanhos de grupo; o produto tem junção (a unidade libera quando a última mesa dela libera) e quatro tamanhos. **No fim:** apagar `docs/prototype/race/` e `docs/prototype/wait/` com `git rm` e deixar só o `README.md`, com as medidas.
- **Resultado:** o grupo entra na fila, recebe o segredo do link e uma faixa de espera calculada por sorteio sobre as permanências medidas da casa, condicionada ao tempo que cada mesa já está ocupada, às reservas que vêm e ao ritmo da noite. A faixa é estável entre consultas, nunca um número só, nunca com teto no passado, e marcada como inicial quando falta histórico. Chamar reserva a mesa pelo mesmo caminho da reserva, recusa mesa com grupo sentado e abre a contagem da tolerância. Toda saída da chamada que não seja sentar cancela a reserva de apoio e devolve a mesa na mesma transação. A posição conta quem espera ou foi chamado, por ordem de entrada, e nunca aumenta. O limite de entrada é alto por endereço e baixo por sessão. `seatline:wait-benchmark` imprime, com semente fixa, o acerto nos três ritmos e a comparação com o número único.
- **Testes que não podem faltar:** duas chamadas simultâneas para a mesma mesa, uma ganha; chamada contra reserva pelo link no mesmo quarto; chamar para mesa com grupo sentado é recusado; cliente chamado sai pelo link, é tirado, tem a chamada desfeita ou vence a tolerância, e em cada caso a mesa fica livre e sem quarto; tolerância da chamada (20 min) maior que a da reserva (15 min): o `tick` não solta a mesa antes; posição depois de saída, chamada, chamada desfeita e não comparecimento; duas entradas no mesmo segundo com posições diferentes; 40 entradas do mesmo endereço em uma hora passam, e a consulta com segredo certo não conta no limite; faixa com zero histórico, com 29 e com 30 permanências; mesa ocupada há mais tempo que todas as medidas não é dada como livre agora; mesa com reserva em 40 min não conta para a fila; mesma entrada e mesmo minuto dão a mesma faixa; segredo da fila em nenhuma tabela em claro; prune limpa a fila; benchmark dentro dos limites do critério 28; cálculo para 40 grupos e 60 mesas em menos de 300 ms.
- **Prova** (um comando por vez):
  1. `PESADO composer check`
  2. `PESADO composer race`
  3. `PESADO composer race:pg`
  4. `PESADO php artisan seatline:wait-benchmark`
- **Critérios:** 17 (chamada), 18 (chamada), 27, 28, 29, 30, 32, 34, 41 (acerto), 43 (fila), 44 (fila) e as regras de 25, 26, 31 e 33.

### T5: telas do turno e o resto da reserva pública

- **Papel, modelo, effort:** dev-front, opus, high. **Depende de:** T2, T3.
- **Arquivos:** `app/Livewire/Staff/{FloorView,ReservationsView,FloorEditor}.php` e as views; `app/Livewire/Booking/{Form,Show}.php` e as views (cancelar pelo link, cancelamento fora do prazo, recusas por limite de contato e de endereço); `app/Services/Floor/FloorService.php` (junções; desativar com lista de afetadas); `app/Services/Shift/**` (o que a tela precisar a mais); `resources/js/**` (seleção de mesas para juntar); `routes/{web,staff}.php`; `e2e/support/screens.ts`; `tests/Feature/{Staff,Screens}/**`; `e2e/{shift,booking}.spec.ts`.
- **Resultado:** a vista Salão fica completa. Todos os estados da mesa que não dependem da fila aparecem com sinal além da cor: livre, reservada com hora, ocupada, virando, atrasada, fora de uso; mesas juntas aparecem ligadas; as reservas ficam presas no relógio da noite, e escolher uma mesa mostra só as dela. Do cartão da mesa saem as ações: sentar, liberar, mover, mudar tamanho, cancelar, marcar não comparecimento, sentar sem reserva. A recusa "mesa 4 ainda ocupada: libere ou mova" e a "a mesa acabou de ser ocupada" aparecem na tela. O conflito por permanência aparece antes do horário, com a oferta de mover. A vista Reservas é a tabela do dia, com filtro por estado, as faltas do contato em cada linha e o formulário de criar reserva da recepção, inclusive para grupo acima do máximo do link e com escolha de mesa. No editor, o gerente seleciona de 2 a 4 mesas e junta, e desativar mesa com reservas mostra a lista. O aviso de agendador parado aparece. A recepção recebe 403 no editor. Na reserva pública, o cliente cancela pelo link, vê por escrito por que foi recusado quando passa de um limite e, na noite em que o relógio volta, vê os dois "01:15" com a diferença escrita.
- **Prova** (um comando por vez):
  1. `PESADO composer check`
  2. `SALAO npm run build`
  3. `SALAO npm run e2e:one -- e2e/shift.spec.ts`
  4. `SALAO npm run e2e:one -- e2e/booking.spec.ts`
  5. `SALAO npm run e2e:one -- e2e/layout.spec.ts --grep <tela>`, uma tela por comando: salão, reservas, criar reserva, editor com junção, página da reserva
  6. `TELA npm run shots -- --grep staff`
  
  Mais os prints olhados e guardados: salão vazio, salão cheio com 60 mesas, conflito, mesa atrasada, reservas vazia e com 200 linhas, criar reserva, editor com junção e página da reserva cancelada, em 375, 768 e 1440 px, nos dois temas; salão e reservas também em 320 e 1920 px.
- **Critérios:** 6, 10, 14 (tela), 17 e 18 (mensagens), 22 (tela), 23, 24 (virando, atrasada, fora de uso, juntas), 35 (ações e Reservas), 36, 37, 40, 42 (403); 46, 47 e 48 nessas telas.

### T6: telas da fila, relatório, bloqueios e ajustes

- **Papel, modelo, effort:** dev-front, opus, high. **Depende de:** T4, T5.
- **Arquivos:** `app/Livewire/Waitlist/{Join,Show}.php` e as views; `app/Livewire/Staff/{DoorQueue,ReportView,Notices,Closures,Settings}.php` e as views; o estado "chamada" na planta (`app/Livewire/Staff/FloorView.php` e `app/Services/Shift/**`); cartaz da porta com QR em `/painel/porta` (para imprimir); componente do QR em SVG; rotas da fila; `e2e/support/screens.ts`; `tests/Feature/{WaitlistScreens,Staff}/**`; `e2e/waitlist.spec.ts`.
- **Resultado:** quem chega aponta o celular para o QR da porta, informa nome e pessoas e recebe um cartão de menu com a posição como maior elemento, a faixa de espera, a explicação de que grupo menor pode ser chamado antes e, quando for o caso, o aviso de estimativa inicial. A página se atualiza sozinha e funciona sem JavaScript com o botão de atualizar. Chamado, o cartão vira "sua mesa está pronta" com a contagem da tolerância. O cliente sai da fila pelo link. No painel, a fila fica na porta: coluna estreita à esquerda da planta e, no celular, gaveta que sobe do rodapé. A recepção inclui grupo, mostra o QR do link dele, chama a partir da mesa livre na planta (com o próximo que cabe sugerido), desfaz a chamada, senta ou tira da fila; a mesa chamada aparece na planta com a contagem. A vista Relatório mostra o acerto da estimativa, as faltas de reserva e de chamada e os avisos, com reenviar. Bloqueios ficam na vista Reservas e listam as reservas do período ao salvar. Ajustes da casa (turnos, tolerâncias, permanências, limites) ficam no menu da casa. A recepção recebe 403 em bloqueios e ajustes.
- **Teste que não pode faltar** (Pest, pelas telas): 40 grupos entram na fila pelo mesmo endereço em uma hora e cada um consulta a própria página sem bloqueio.
- **Prova** (um comando por vez):
  1. `PESADO composer check`
  2. `SALAO npm run build`
  3. `SALAO npm run e2e:one -- e2e/waitlist.spec.ts`
  4. `SALAO npm run e2e:one -- e2e/layout.spec.ts --grep <tela>`, uma tela por comando: entrar na fila, página da fila, salão com fila, relatório, bloqueios, ajustes, cartaz
  5. `TELA npm run shots -- --grep waitlist` e `TELA npm run shots -- --grep report`
  
  Mais os prints olhados e guardados: entrar, esperando, estimativa inicial, chamado, tolerância vencida, saiu e link inválido em 320 e 375 px; salão com a fila vazia, com 3 e com 40 grupos, mesa chamada, relatório vazio e cheio, bloqueios com reservas afetadas, ajustes, em 375, 768 e 1440 px; tudo nos dois temas.
- **Critérios:** 24 (chamada), 25, 26, 27 (tela), 29 (tela), 30 (texto), 31, 32, 33, 34 (pela tela), 35 (porta e Relatório), 38, 39, 41, 42 (403), 43 (fila); 46, 47 e 48 nessas telas.

### T7: testes de ponta a ponta, bancos e checklist

- **Papel, modelo, effort:** tester, sonnet, high. **Depende de:** T6.
- **Arquivos:** `e2e/journey.spec.ts` (reserva pelo link, turno, reserva por telefone com grupo acima do máximo, fila pela porta, chamada, não comparecimento, cancelamento) e os que faltarem por critério; teste de teclado na planta, no relógio da noite e no editor; conferência de que toda rota de tela está em `e2e/support/screens.ts` com todos os estados (um teste falha se uma rota ficar de fora); `app/Console/Dev/VerifyInstallCommand.php`; `docs/test-checklist.html` (página única, marcável, com feliz, falha e borda por critério); `docs/validacao.md` com o comando de cada critério; correções em `app/**` e `resources/**` do que os testes acharem, cada uma com o teste que falhava.
- **Resultado:** cada critério de 1 a 48 tem um teste ou um comando escrito que o confere, a suíte de PHP inteira passa em SQLite e em PostgreSQL, e a instalação do zero é conferida por comando. A matriz de navegadores está completa e pronta para o CI; aqui rodou só o que mudou, no Chrome. O que não dá para provar neste Mac fica escrito: matriz dos três navegadores e MySQL como "pendente do CI"; celular físico e e-mail real como "não testado".
- **Prova** (um comando por vez):
  1. `PESADO composer check`
  2. `PESADO composer check:pg`
  3. `PESADO composer race`
  4. `PESADO composer race:pg`
  5. `SALAO npm run build`
  6. `SALAO npm run e2e:one -- e2e/journey.spec.ts`
  7. `SALAO npm run e2e:one -- <arquivo>`, um comando para cada teste de página que esta tarefa criou ou mudou
  8. `PESADO php artisan seatline:verify-install`
- **Critérios:** 1, 2, 16, 20, 43, 45, 46, 47, e a regressão de todos os outros.

### T8: repositório, página do projeto e CI

- **Papel, modelo, effort:** dev-front, opus, medium. **Depende de:** T6.
- **Arquivos:** `site/**` (HTML e CSS sem build, JavaScript próprio e pequeno, fonte e licença, `site/media/`); relógio de demonstração (`SEATLINE_DEMO_START`, ignorado em produção, com teste); `app/Console/Dev/RecordNightCommand.php` (roda a casa de exemplo quarto a quarto e grava em `site/media/night.json` o estado do salão); `e2e/media/video.spec.ts` (quadros do Chrome pelo CDP, montados com o `ffmpeg` do sistema); `README.md`, `README.en.md`, `LICENSE` (MIT), `CONTRIBUTING.md`, `CODE_OF_CONDUCT.md`, `SECURITY.md`, `.github/ISSUE_TEMPLATE/**`, `.github/PULL_REQUEST_TEMPLATE.md`, `.github/workflows/ci.yml`, `.github/workflows/pages.yml` (`upload-pages-artifact` e `deploy-pages` em jobs separados, com `needs`); `docs/first-issues.md`; `docs/owner-steps.md` (publicar, ligar o Pages, conferir o CI nos três bancos e nos três navegadores, WhatsApp e SMS, e-mail real, celular físico); `app/Console/Dev/VerifyReleaseCommand.php`; `e2e/site.spec.ts`.
- **CI:** jobs `lint`, `test-sqlite`, `test-postgres`, `test-mysql` (estilo, análise, testes e corrida em cada banco), `e2e` (instala Chromium, Firefox e WebKit com `npx playwright install --with-deps`, roda a matriz inteira, um navegador por job, e guarda o rastro quando falha) e `audit` (`composer audit` e `npm audit`).
- **Resultado:** a página segue a ficha. A primeira dobra é a planta do salão à noite em tela cheia, com a fila na porta à esquerda, o relógio da noite embaixo e o cartão de menu com o nome em Bodoni Moda de 44 px; a navegação é a legenda da planta. Arrastar o relógio reproduz uma noite gravada do produto: as mesas acendem e apagam, a fila anda. As seções vêm na ordem da ficha: reserva, fila de espera, a mesa vira, relatório da noite; o fechamento é o salão vazio às 23h30 e o relatório. Prints e vídeo são reais. Sem JavaScript e com `prefers-reduced-motion` tudo continua legível, e os dois temas funcionam. A página não mostra obra: traz um link curto para os limites conhecidos, que ficam no README. O README explica instalação, `seatline:install`, cron do agendador, proxy confiável (`TRUSTED_PROXIES`), troca da `APP_KEY` e limites conhecidos. O repositório tem tudo o que o programa pede e nada com caminho do Mac ou nome do dono.
- **Prova** (um comando por vez):
  1. `PESADO php artisan seatline:record-night`
  2. `SALAO npm run build`
  3. `SALAO env E2E_PORT=4373 npm run e2e:one -- e2e/site.spec.ts`
  4. `TELA env E2E_PORT=4373 npm run shots -- --grep video`
  5. `php artisan seatline:verify-release` (confere: arquivos de comunidade e licença presentes, YAML dos workflows válido, nenhum caminho do Mac, usuário ou nome do dono em arquivo ou em `git log`, nenhum arquivo `.mjs`, `.py` ou `.sh`, `site/` sem pedido a outro domínio, mídia existente e com tamanho maior que zero)
  
  Mais a página olhada em 320, 375, 768, 1440 e 1920 px, nos dois temas.
- **Critérios:** 20 (CI), 46 (CI e página), 48 (página), 49, 50.

### T9: QA com prints e vídeo reais

- **Papel, modelo, effort:** qa, opus, high. **Depende de:** T7, T8.
- **Arquivos:** `docs/validacao.md` (final: critério, comando, saída ou evidência, data, e o estado: passou, bloqueia, não testado ou pendente do CI), `docs/evidencias/**` (prints de todas as telas e o vídeo), `site/media/**` (regravados da versão final), `docs/revisao.md` (laudo por critério e por item da ficha de desenho, com a tela ao lado da ficha). Correção pequena entra com teste; o resto volta para a tarefa de origem, descrito no laudo.
- **Resultado:** alguém que não escreveu o código seguiu o README numa cópia limpa, conferiu cada um dos 50 critérios, abriu cada tela por conta própria e olhou, nos dois temas. Os prints e o vídeo são do produto rodando, gravados nesta tarefa. O laudo diz o que passou, o que bloqueia, o que ficou sem teste (celular físico, e-mail real, WhatsApp e SMS) e o que está **pendente do CI**: MySQL (critério 20) e a matriz de Chromium, Firefox e WebKit em todas as larguras (critério 46). O laudo não dá o projeto como pronto: diz "pronto para publicar", e o pronto só vale depois do CI verde, conferido pelo roteiro de `docs/owner-steps.md`. Nada sobrou rodando.
- **Prova** (um comando por vez):
  1. `PESADO composer check`
  2. `PESADO composer check:pg`
  3. `PESADO composer race`
  4. `PESADO composer race:pg`
  5. `PESADO php artisan seatline:wait-benchmark`
  6. `SALAO npm run build`
  7. `SALAO npm run e2e:one -- e2e/smoke.spec.ts`
  8. `SALAO npm run e2e:one -- e2e/journey.spec.ts`
  9. `PESADO php artisan seatline:verify-install`
  10. `TELA npm run shots -- --grep <grupo>`, um comando por grupo: public, floor, staff, waitlist, report, site, video
  11. `php artisan seatline:verify-release`
  12. `python3 ../programa/bin/faxina`
- **Critérios:** todos, de 1 a 50.

## Riscos

1. **`csp_safe` do Livewire com o arrastar do editor e do relógio, sem exceção de estilo.** O modo seguro restringe expressões do Alpine. Saída: lógica em `resources/js`, registrada com `Alpine.data`; posição das mesas por atributo do SVG. A T1 liga a CSP para o risco aparecer cedo.
2. **MySQL e dois dos três navegadores não rodam neste Mac.** A chave única, o impasse e as telas em Firefox e WebKit só são provados quando o CI rodar, depois da publicação. A primeira rodada pode reprovar; o roteiro do dono manda abrir a correção antes de dar como pronto.
3. **Binários do PostgreSQL chamados pelo PHP.** Conferido só que o pacote os traz. Se não rodarem, a prova em PostgreSQL também vira pendente do CI, e as corridas entre operações ficam sem prova local.
4. **A estimativa depende de a noite parecer com o histórico.** Medido no protótipo: 79% de acerto no ritmo igual, 73% com a noite 15% mais lenta. O produto mede o acerto real e mostra à casa; se cair, o limite do critério 28 acusa.
5. **Planta com 60 mesas em 320 px.** A ficha manda a planta ocupar a tela e ser arrastada; a T2 confere com 60 mesas se os alvos passam de 24 px e se o teclado alcança todas.
6. **Seis papéis de cor para sete estados de mesa.** Atrasada e conflito não têm cor própria na ficha. Saída: ícone e texto. Se não bastar, a T2 registra e leva a quem cuida da ficha.
7. **Agendador parado em produção.** Chamadas e atrasos deixam de mudar de estado. O painel avisa; a mesa ocupada continua ocupada; o README explica o cron.
8. **Consulta a cada 10 s com muita gente na fila.** 200 clientes são 20 requisições por segundo de leitura com cache. Não medido; a T7 mede uma vez, fora da fila pesada, e registra.
9. **Trava da casa na criação de reserva.** Põe em fila as reservas novas de uma casa. Não medido em PostgreSQL com 40 processos; a T3 mede no teste de corrida.
10. **Relógio de demonstração.** Deslocar o relógio da aplicação pode vazar para produção. Saída: ignorado em `APP_ENV=production`, com teste.
11. **A ficha de desenho ainda está sendo fechada por outro time.** Se ela mudar depois da T2, a tela acompanha a ficha, não o contrário.

## Depende do dono

- Publicar no GitHub (repositório `seatline`) e ligar o GitHub Pages; só então o CI roda e confere o MySQL e os três navegadores.
- WhatsApp e SMS: conta e credenciais.
- Servidor de e-mail real para conferir a entrega fora do mailer `log`.
- Conferir num celular físico.

## Checklist do pronto

- [ ] Os 50 critérios com comando e saída em `docs/validacao.md`.
- [ ] `composer race` e `composer race:pg` passam, e a contraprova falha quando deve.
- [ ] Benchmark da espera dentro dos limites, com a saída registrada.
- [ ] Toda rota de tela está em `e2e/support/screens.ts`, com todos os estados.
- [ ] Prints de todas as telas, nos dois temas, olhados, em `docs/evidencias/`, e a tela conferida ao lado da ficha de desenho.
- [ ] Vídeo e prints de `site/` gravados do produto rodando.
- [ ] Laudo de quem não escreveu o código em `docs/revisao.md`.
- [ ] README com instalação, `seatline:install`, cron do agendador, proxy confiável e limites conhecidos; versão curta em inglês.
- [ ] Nenhum nome em português no código e nenhuma ferramenta fora do PHP, salvo o Playwright.
- [ ] Nenhum caminho do Mac, usuário ou nome do dono em arquivo, print, vídeo ou commit.
- [ ] Nenhum processo, navegador ou pasta temporária sobrando (`../programa/bin/faxina`).
- [ ] **Depois da publicação:** CI verde em SQLite, PostgreSQL e MySQL e na matriz de Chromium, Firefox e WebKit. Até lá esses itens ficam "pendente do CI" e o projeto não é dado como pronto.
