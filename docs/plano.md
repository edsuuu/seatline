# seatline: plano de implementação

> Para quem executa: tarefa por tarefa, com teste primeiro. Leia antes `../programa/pedidos/seatline.md` (pedido do dono, vale mais que este plano), `docs/objetivo.md` e `docs/arquitetura.md`. Este plano não repete o que está lá.

**Objetivo:** o restaurante recebe reservas por link e organiza a fila da porta, com o mapa do salão como centro do turno, sem nunca entregar a mesma mesa a dois grupos e com espera informada em faixa honesta.

**Stack:** PHP 8.4, Laravel 13.49.0, Livewire 4.4.13 (componentes de classe, `csp_safe`), bacon/bacon-qr-code 3.1.1, Tailwind 4.3.5, Vite 8.4.5, laravel-vite-plugin 3.2.2, SQLite 3.54 no desenvolvimento. Prova local em PostgreSQL 18.7 (`embedded-postgres` 18.7.0-beta.19, só em `tools/pg/`). CI com PostgreSQL 18 e MySQL 8.4. Teste: Pest 5.5.0, Larastan 3.16.0, Pint 1.33.0, Playwright 1.66.1 com o Chrome instalado. Fonte Bodoni Moda (`@fontsource-variable/bodoni-moda` 5.3.1, OFL) e ícones Lucide (ISC).

**Skills:** `ponytail`, `clean-code`, `clean-architecture`, `system-design`, `style-edsu` (ler o bloco de cada coisa que tocar), `laravel-best-practices`. Nas telas e na página, `front-end-design-system`.

## Fluxo

T1 fio completo → (T2 identidade e mapa ∥ T3 regras da reserva e do turno) → (T4 fila e estimativa ∥ T5 telas do turno) → T6 telas da fila → (T7 testes de ponta a ponta ∥ T8 repositório, página e CI) → T9 QA

Resultado esperado: os 44 critérios de `docs/objetivo.md` com comando e saída em `docs/validacao.md`, e `site/` com prints e vídeo do produto rodando.

## Cenários que o pedido não cita e o plano cobre

- Duas recepções mexendo na mesma mesa no mesmo instante (chamar, sentar, mover). T3 e T4.
- Grupo que fica além do previsto e colide com a reserva seguinte. T3 e T5.
- Cliente que chega cedo, grupo que muda de tamanho, reserva enviada duas vezes. T3.
- Mesa ou junção desativada, ou bloqueio criado, com reservas já feitas. T3 e T5.
- E-mail fora do ar e agendador parado. T3 e T5.
- Casa nova, sem histórico para estimar a espera; noite mais lenta que o costume. T4.
- Turno que atravessa a meia-noite e a noite da mudança de relógio, com o servidor em outro fuso. T1.
- Um contato tentando ocupar a casa inteira pelo link. T3.

## Regras globais

- Três prefixos, usados nas provas. Servidor não usa `vez`.
  - `PESADO` = `CARGO_BUILD_JOBS=2 GOMAXPROCS=2 python3 ../programa/bin/vez pesado 3`: `composer install`, `composer check`, `composer check:pg`, `composer corrida`, `composer corrida:pg`, `npm ci`, o benchmark.
  - `SALAO` = `python3 ../programa/bin/vez seatline 1 python3 ../programa/bin/vez pesado 3`: `npm run build` e `npm run e2e` (que faz o build antes). Uma vaga só para o projeto, porque escrevem em `public/build` e sobem servidor.
  - `TELA` = `python3 ../programa/bin/vez seatline 1 python3 ../programa/bin/vez tela 1`: prints e vídeo, sempre com o Chrome sem janela e perfil próprio em pasta temporária. Captura só a página do produto.
- Portas só as de `docs/arquitetura.md` (4370 a 4379), em `127.0.0.1`. O teste de navegador lê `E2E_PORT` (4372 por padrão), cria o SQLite numa pasta de `mktemp` a cada execução e não reaproveita servidor (`reuseExistingServer: false`). Quem sobe servidor, PostgreSQL ou navegador encerra pelo PID, em `finally` ou `trap`, mesmo quando o teste falha, e confere no fim.
- Temporários só em `mktemp -d /private/tmp/seatline-XXXXXX`. Apagar só pelo caminho escrito por extenso.
- Nenhuma dependência além da stack. A T1 instala todas, com versão exata; `composer.lock` e `package-lock.json` versionados. As outras tarefas não mexem neles.
- `table_slots` só é escrita por `TableHoldService`. Estado de reserva e de fila só muda por `UPDATE` condicional. `lockForUpdate()` não vale como garantia: a garantia é a chave única.
- Tempo é inteiro em UTC. Nenhuma coluna e nenhuma comparação com data e hora local. `Domain` não lê relógio: recebe o instante.
- Teste de corrida não usa `RefreshDatabase` nem `:memory:`: banco em arquivo ou PostgreSQL, com `migrate:fresh`.
- As migrações deste projeto novo estão autorizadas pelo dono. Tabela ou coluna fora de `docs/arquitetura.md`: registre o motivo antes de criar.
- Estilo `style-edsu`: `declare(strict_types=1)`, classes `final`, retorno cedo, sem abreviação, `Log::channel('seatline')` com mensagem fixa, escrita em `try/catch`, conjunto em `DB::transaction()`, rota de tela com `Route::view()` e Blade intermediária, `mount()` primeiro e `render()` por último, sem `@php` na Blade, classe condicional com `@class`, cor e classe nunca saem do PHP, código em inglês e tela em português.
- Testes rodam com `.env.testing`. Dado pessoal é sempre gerado; nenhum e-mail, nome ou caminho do dono em arquivo, print, vídeo ou commit. Caminho sempre relativo.
- Decisão tomada durante a tarefa vai em `docs/decisoes/T<n>.md`, um arquivo por tarefa.
- Commits locais, pequenos, uma linha (`feat: ...`, `fix: ...`), só com os seus arquivos (`git commit -- <arquivos>`), sem coautoria de IA, sem push.
- Simplificação consciente leva comentário `ponytail:` com o teto e a saída.
- O que não foi executado é escrito como não testado.
- Quem entrega tela roda `tools/midia/prints.mjs <grupo>`, olha as imagens em 375, 768 e 1440 px, corrige e guarda em `docs/evidencias/design/`.

## Quem mexe em quê nas tarefas paralelas

| Par | Uma | Outra |
|---|---|---|
| T2 ∥ T3 | T2: `resources/**` menos `resources/views/mail/**`, `public/**`, `app/Livewire/**`, `app/Services/Floor/**`, `routes/web.php`, `routes/painel.php`, `tools/midia/prints.mjs`, `tests/Feature/{Floor,Screens}/**`, `tests/e2e/{reserva,mapa}.spec.ts`, `docs/evidencias/design/**`. Teste de navegador na porta 4372 | T3: `app/Domain/**`, `app/Services/{Booking,Notices,Shift}/**`, `app/Console/**`, `app/Mail/**`, `app/Models/**`, `app/Providers/**`, `database/**`, `config/**`, `routes/console.php`, `resources/views/mail/**`, `tests/{Unit,Corrida}/**`, `tests/Feature/{Booking,Shift,Notices,Closures}/**`. Não roda build nem teste de navegador |
| T4 ∥ T5 | T4: `app/Domain/{WaitEstimator,WaitlistStatus}.php`, `app/Services/Waitlist/**`, `app/Console/{WaitBenchmarkCommand,TickCommand}.php`, `app/Mail/Waitlist*.php`, `resources/views/mail/waitlist/**`, `app/Models/WaitlistEntry.php`, migração, fábrica e semeador da fila, `tests/Unit/Domain/WaitEstimatorTest.php`, `tests/Feature/Waitlist/**`, `tests/Corrida/Chamada*`. Não roda build nem teste de navegador | T5: `app/Livewire/Staff/**` e as views delas, `app/Services/Floor/**`, `resources/{css,js}/**`, `resources/views/**` menos `mail`, `routes/painel.php`, `tools/midia/prints.mjs`, `tests/Feature/Staff/**`, `tests/e2e/turno.spec.ts`, `docs/evidencias/design/painel/**`. Teste de navegador na porta 4372 |
| T7 ∥ T8 | T7: `tests/**` menos `tests/e2e/site.spec.ts`, `playwright.config.ts`, `tools/conferir-instalacao.sh`, `docs/checklist-de-teste.html`, `docs/validacao.md`, e correções em `app/**` e `resources/**`. Porta 4372 | T8: `site/**`, `README.md`, `README.en.md`, `LICENSE`, arquivos de comunidade, `.github/**`, `docs/primeiras-tarefas.md`, `docs/roteiro-do-dono.md`, `tools/midia/{video,gravar-noite}.mjs`, `tools/conferir-publicacao.sh`, `tests/e2e/site.spec.ts`. Portas 4373 (produto) e 4374 (página) |

`resources/css/app.css` (tokens) e `resources/views/components/ui/**` ficam congelados depois da T2: faltou componente, crie no espaço da sua tarefa e registre. A T3 mantém as assinaturas públicas que as telas da T1 já chamam (`book`, `seat`, `release`); parâmetro novo entra opcional. Em tarefa paralela, falha de estilo, análise ou teste em arquivo da outra não é sua: confira com `git status` e rode a prova de novo no fim.

## Tarefas

### T1: fio completo, da reserva pelo link à mesa ocupada no painel

- **Papel, modelo, effort:** dev-back, opus, high. **Depende de:** nada.
- **Arquivos:** projeto Laravel (criado numa pasta temporária e trazido para cá, preservando `docs/` e `.git`); `composer.json` com os scripts `setup`, `dev`, `check`, `check:pg`, `corrida`, `corrida:pg` e todas as dependências da stack; `package.json` com todas as do front; `.env.example`, `.env.testing`, `.gitignore`; `config/app.php` (UTC), `config/database.php` (SQLite com WAL, `busy_timeout` e `transaction_mode` IMMEDIATE), `config/livewire.php` (classe, `csp_safe`), `config/logging.php` (canal `seatline`), `config/seatline.php`; migrações de `venues`, `service_periods`, `dining_tables`, `reservations`, `table_slots` e `users`, com as colunas de `docs/arquitetura.md` e os `CHECK` nos três bancos; `app/Domain/{SlotClock,Availability,SeatingPlan,ReservationStatus}.php` (mesa única; junção é da T3); `app/Services/Booking/{TableHoldService,ReservationService}.php` (reservar, sentar, liberar); modelos e fábricas; `app/Http/Middleware/SecurityHeaders.php`; `app/Livewire/Booking/{Form,Show}.php`, `app/Livewire/Staff/{Login,ShiftBoard}.php` e views simples; `routes/{web,painel}.php`; relógio de demonstração e de teste (`SEATLINE_DEMO_START`, `SEATLINE_FAKE_NOW`); semeador da casa de exemplo (12 mesas com posição, turnos de almoço e jantar que atravessa a meia-noite, acesso de exemplo gerado e impresso); `tools/pg/**`; `phpunit.xml`, `phpunit.corrida.xml`, `pint.json`, `phpstan.neon`, `playwright.config.ts`; `tests/Unit/Domain/**`, `tests/Corrida/**`, `tests/Feature/Booking/**`, `tests/e2e/support/test.ts` (derruba o teste com violação de CSP ou erro de console) e `tests/e2e/fio.spec.ts`.
- **Resultado:** numa instalação limpa, a pessoa abre `/reservar`, escolhe data, pessoas e horário, confirma e cai na página da reserva; a equipe entra em `/painel`, vê a reserva na lista do turno, senta o grupo e libera a mesa. A reserva só existe com todos os quartos dela em `table_slots`, e a chave única impede a segunda. Envio repetido devolve a mesma reserva. Horário inválido enviado direto ao servidor é recusado.
- **Testes que não podem faltar:** 40 processos na mesma mesa e horário; horários deslocados atravessando a meia-noite; 6 mesas e 40 pedidos de qualquer mesa; contraprova com barreira (consulta e grava, sem a chave, tem de deixar passar); reserva das 23:30 no dia de serviço certo; os dois "01:15" de `America/New_York` em 01/11/2026 e a sobreposição real recusada; horários inexistentes de 14/03/2027 e de `Europe/Lisbon` em 28/03/2027; tudo de novo com `TZ=UTC`, `America/Sao_Paulo` e `Pacific/Auckland`; `idempotency_key` repetida; falha forçada no meio da gravação não deixa quarto solto.
- **Prova:** `PESADO composer check && PESADO composer corrida && PESADO composer corrida:pg && SALAO npm run e2e -- fio`
- **Critérios:** 2, 8, 10, 11, 12, 13, 14, 15, 17 (SQLite e PostgreSQL), 38 (reserva), 40, e o esqueleto de 1, 3, 4 e 7.

### T2: identidade, mapa do salão à noite e reserva pública pronta

- **Papel, modelo, effort:** dev-front, opus, high. **Depende de:** T1.
- **Arquivos:** `resources/css/app.css` (tokens em `@theme`); `public/fonts/` (Bodoni Moda WOFF2 e `OFL.txt`); `resources/views/components/{ui,icon}/**` (ícones Lucide copiados, com a licença); layouts do cliente e do painel; rota e views de `/design-system` (só local); `app/Livewire/Staff/FloorMap.php` e a view (SVG do salão à noite, com os estados que a T1 já tem: livre, reservada às HH:MM, ocupada há N min); `app/Livewire/Staff/FloorEditor.php`, a view e `resources/js/floor-editor.js` (criar mesa, forma, lugares, arrastar com mouse, toque e teclado, elementos fixos com rótulo); `app/Services/Floor/FloorService.php` (mesas e elementos); views finais de `Booking/Form`, `Booking/Show` e `Staff/Login`; `tools/midia/prints.mjs`; `tests/Feature/{Floor,Screens}/**`; `tests/e2e/{reserva,mapa}.spec.ts`.
- **Resultado:** o produto ganha a cara dele. O painel abre no mapa do salão à noite: toalhas brancas, vela acesa na mesa ocupada, plaqueta de latão na reservada, cada mesa um botão com rótulo acessível e uma lista ao lado que repete o estado. O gerente monta o salão no editor e o turno mostra o que foi salvo. A reserva pública vira o cardápio: linho, tinta verde, filete de latão, horários por turno, todos os estados (sem vaga, carregando, erro, lotou enquanto escolhia, nome longo, muitos horários, grupo acima do máximo). Contraste dos tokens conferido por script e registrado.
- **Prova:** `PESADO composer check && SALAO npm run e2e -- reserva mapa && TELA node tools/midia/prints.mjs publico mapa`, mais os prints olhados um a um e guardados em `docs/evidencias/design/`: reserva, página da reserva, entrada, mapa e editor em 375, 768 e 1440 px; o mapa com 12 e com 60 mesas.
- **Critérios:** 3, 4, 6, 18, 21 (os três estados), 41 e 42 nessas telas.

### T3: regras completas da reserva e do turno

- **Papel, modelo, effort:** dev-back, opus, high. **Depende de:** T1.
- **Arquivos:** migrações de `table_combinations`, `combination_table`, `closures` e `notices`; `app/Domain/{SeatingPlan,Availability}.php` (junção, bloqueio, antecedência, horizonte, máximo por link); `app/Services/Booking/ReservationService.php` (cancelar, mover, mudar tamanho, chegar cedo, sentar sem reserva, não comparecimento, limite por contato) e `TableHoldService.php` (estender permanência); `app/Services/Notices/NoticeService.php`, `app/Mail/Reservation*.php`, `resources/views/mail/**`; `app/Services/Shift/ShiftBoardService.php` (dados prontos do turno para um instante: chegadas, atrasadas, sentadas, estado de cada mesa, conflitos, linha do tempo); `app/Console/{TickCommand,PruneCommand}.php` e `routes/console.php`; limites por endereço em `app/Providers/**`; modelos e fábricas novos; semeador com uma noite cheia e 30 dias de histórico; `tests/Unit/Domain/**`, `tests/Corrida/**`, `tests/Feature/{Booking,Shift,Notices,Closures}/**`.
- **Resultado:** os serviços cobrem a vida inteira da reserva. Junção cadastrada entra na escolha da mesa (mesa única primeiro, menor sobra) e ocupa os quartos de cada mesa dela. Cancelar e liberar devolvem a mesa na hora. Mover e mudar tamanho são tudo ou nada. Quem fica além do previsto segura a mesa enquanto livre, e o conflito com a reserva seguinte aparece nos dados do turno com as mesas livres para onde mover. Bloqueio some da oferta e é conferido de novo dentro da transação. Aviso nasce na mesma transação, é entregue depois do commit e repetido pelo `tick`. O `tick` marca não comparecimento, estende permanência, reenvia avisos e grava a última passada; rodar duas vezes não muda nada. `seatline:prune` anonimiza e apaga quartos antigos.
- **Testes que não podem faltar:** 40 processos com junções que dividem uma mesa; mover contra reservar na mesma mesa; sentar sem reserva contra reserva pelo link; grupo de 7 só com junção livre; cancelamento depois do prazo recusado; limite por contato e por endereço; envio de e-mail que falha não desfaz a reserva e é repetido até 5 vezes; `tick` em dois processos ao mesmo tempo; bloqueio com reservas existentes devolve a lista; log sem nome, e-mail ou telefone; anonimização mantém `seated_at` e `left_at`.
- **Prova:** `PESADO composer check && PESADO composer corrida && PESADO composer corrida:pg`
- **Critérios:** 5, 7, 9, 16 (mover e sentar sem reserva), 19 (escolha da mesa), 32, 33, 34, 35, 36 e 39 nas regras; 10 com junção.

### T4: fila e estimativa honesta

- **Papel, modelo, effort:** dev-back, opus, xhigh. **Depende de:** T3.
- **Arquivos:** migração, modelo, fábrica e semeador de `waitlist_entries`; `app/Domain/{WaitEstimator,WaitlistStatus}.php`; `app/Services/Waitlist/{WaitlistService,WaitQuoteService}.php` (entrar, chamar, desfazer chamada, sentar, sair, vencer chamada; faixa de todos de uma vez, com cache; faixa mostrada na entrada; acerto dos últimos 30 dias); `app/Console/WaitBenchmarkCommand.php`; o passo de vencer chamada em `TickCommand.php`; `app/Mail/Waitlist{Joined,Called}.php` e as views; `tests/Unit/Domain/WaitEstimatorTest.php`, `tests/Feature/Waitlist/**`, `tests/Corrida/Chamada*`.
- **Antes de escrever:** ler `docs/prototipo/README.md` e `docs/prototipo/espera/espera.php`. O protótipo tem só mesas únicas e três tamanhos de grupo; o produto tem junção (a unidade libera quando a última mesa dela libera) e quatro tamanhos.
- **Resultado:** o grupo entra na fila, recebe o segredo do link e uma faixa de espera calculada por sorteio sobre as permanências medidas da casa, condicionada ao tempo que cada mesa já está ocupada, às reservas que vêm e ao ritmo da noite. A faixa é estável entre consultas, nunca um número só, nunca com teto no passado, e marcada como inicial quando falta histórico. Chamar reserva a mesa pelo mesmo caminho da reserva e abre a contagem da tolerância; vencida, a entrada vira não comparecimento e a mesa volta. A posição nunca aumenta. `seatline:wait-benchmark` imprime, com semente fixa, o acerto nos três ritmos e a comparação com o número único.
- **Testes que não podem faltar:** duas chamadas simultâneas para a mesma mesa, uma ganha; chamada contra reserva pelo link no mesmo quarto; faixa com zero histórico, com 29 e com 30 permanências; mesa ocupada há mais tempo que todas as medidas não é dada como livre agora; mesa com reserva em 40 min não conta para a fila; mesma entrada e mesmo minuto dão a mesma faixa; posição depois de saída, chamada e não comparecimento; benchmark dentro dos limites do critério 25; cálculo para 40 grupos e 60 mesas em menos de 300 ms.
- **Prova:** `PESADO composer check && PESADO composer corrida && PESADO composer corrida:pg && PESADO php artisan seatline:wait-benchmark`
- **Critérios:** 16 (chamada), 24, 25, 26, 27, 29 e as regras de 22, 28 e 30.

### T5: telas do turno

- **Papel, modelo, effort:** dev-front, opus, high. **Depende de:** T2, T3.
- **Arquivos:** `app/Livewire/Staff/{ShiftBoard,FloorMap,Timeline,FloorEditor,Closures,Notices,Settings}.php` e as views; `app/Services/Floor/FloorService.php` (junções; desativar com lista de afetadas); `resources/js/**` (controle de horário, seleção de mesas para juntar); `routes/painel.php`; o grupo `painel` em `tools/midia/prints.mjs`; `tests/Feature/Staff/**`; `tests/e2e/turno.spec.ts`.
- **Resultado:** a visão do turno fica completa em volta do mapa. Chegadas, atrasadas e sentadas ao lado; linha do tempo por mesa embaixo; o controle de horário leva o salão a qualquer quarto de hora do turno. Todos os estados da mesa aparecem em texto e ícone. Da mesa ou da lista saem as ações: sentar, liberar, mover, mudar tamanho, cancelar, marcar não comparecimento, sentar sem reserva. O conflito por permanência aparece antes do horário, com a oferta de mover. No editor, o gerente seleciona de 2 a 4 mesas e junta; a barra de latão liga as mesas juntas. Bloqueios, avisos (com reenviar) e ajustes da casa têm tela. O aviso de agendador parado aparece. Recepção recebe 403 no que é do gerente. Em 375 px o painel vira abas.
- **Prova:** `PESADO composer check && SALAO npm run e2e -- turno && TELA node tools/midia/prints.mjs painel`, mais os prints olhados e guardados: turno vazio, turno cheio com 60 mesas, conflito, mesa chamada, editor com junção, bloqueios, avisos e ajustes em 375, 768 e 1440 px.
- **Critérios:** 19 (tela), 20, 21, 31, 33, 34, 35, 36, 37; 41 e 42 nessas telas.

### T6: telas da fila, na porta e no celular

- **Papel, modelo, effort:** dev-front, opus, medium. **Depende de:** T4, T5.
- **Arquivos:** `app/Livewire/Waitlist/{Join,Show}.php` e as views; `app/Livewire/Staff/WaitlistPanel.php` e a view; a coluna e a aba da fila em `Staff/ShiftBoard`; cartaz da porta com QR em `/painel/porta` (para imprimir); componente do QR em SVG; rotas da fila; `tests/Feature/WaitlistScreens/**`; `tests/e2e/fila.spec.ts`.
- **Resultado:** quem chega aponta o celular para o QR da porta, informa nome e pessoas e recebe a comanda: a posição em Bodoni, a faixa de espera, a explicação de que grupo menor pode ser chamado antes e, quando for o caso, o aviso de estimativa inicial. A página se atualiza sozinha e funciona sem JavaScript com o botão de atualizar. Chamado, a comanda vira "sua mesa está pronta" com a contagem da tolerância. O cliente sai da fila pelo link. No painel, a recepção inclui grupo, mostra o QR do link dele, chama a partir da mesa livre no mapa (com o próximo que cabe sugerido), desfaz a chamada, senta ou tira da fila, e vê o acerto da estimativa nos últimos 30 dias.
- **Prova:** `PESADO composer check && SALAO npm run e2e -- fila && TELA node tools/midia/prints.mjs fila`, mais os prints olhados e guardados: entrar, esperando, estimativa inicial, chamado, tolerância vencida, saiu e link inválido em 375 px; painel da fila vazio, com 3 e com 40 grupos em 375, 768 e 1440 px.
- **Critérios:** 22, 23, 24 (tela), 26 (tela), 27 (texto), 28, 29, 30, 38; 41 e 42 nessas telas.

### T7: testes de ponta a ponta, três bancos e checklist

- **Papel, modelo, effort:** tester, sonnet, high. **Depende de:** T6.
- **Arquivos:** `tests/e2e/jornada.spec.ts` (reserva pelo link, turno, fila pela porta, chamada, não comparecimento, cancelamento) e os que faltarem por critério; teste de teclado e de `prefers-reduced-motion`; teste de rolagem horizontal em 375, 768 e 1440 px em todas as rotas; `tools/conferir-instalacao.sh` (copia o repositório para uma pasta de `mktemp`, roda `composer setup`, sobe na porta 4372, confere `/reservar` e `/painel`, encerra pelo PID); `docs/checklist-de-teste.html` (página única, marcável, com feliz, falha e borda por critério); `docs/validacao.md` com o comando de cada critério; correções em `app/**` e `resources/**` do que os testes acharem, cada uma com o teste que falhava.
- **Resultado:** cada critério de 1 a 42 tem um teste ou um comando escrito que o confere, a suíte inteira passa em SQLite e em PostgreSQL, e a instalação do zero é conferida por script. O que não dá para testar aqui (MySQL, celular físico, e-mail real) fica escrito como não testado.
- **Prova:** `PESADO composer check && PESADO composer check:pg && PESADO composer corrida && PESADO composer corrida:pg && SALAO npm run e2e && PESADO sh tools/conferir-instalacao.sh`
- **Critérios:** 1, 2, 15, 17, 38, 40, 41, 42, e a regressão de todos os outros.

### T8: repositório, página do projeto e CI

- **Papel, modelo, effort:** dev-front, opus, medium. **Depende de:** T6.
- **Arquivos:** `site/**` (HTML e CSS sem build, JavaScript próprio e pequeno, fonte e licença, `site/media/`); `tools/midia/gravar-noite.mjs` (roda a casa de exemplo com o relógio de demonstração e grava em JSON o estado do salão a cada quarto de hora) e `tools/midia/video.mjs` (quadros do Chrome pelo CDP, montados com o `ffmpeg` do sistema); `README.md`, `README.en.md`, `LICENSE` (MIT), `CONTRIBUTING.md`, `CODE_OF_CONDUCT.md`, `SECURITY.md`, `.github/ISSUE_TEMPLATE/**`, `.github/PULL_REQUEST_TEMPLATE.md`, `.github/workflows/ci.yml` (estilo, análise, testes e corrida em SQLite, PostgreSQL 18 e MySQL 8.4; teste de navegador; `composer audit` e `npm audit`), `.github/workflows/pages.yml` (`upload-pages-artifact` e `deploy-pages` em jobs separados, com `needs`); `docs/primeiras-tarefas.md`; `docs/roteiro-do-dono.md` (publicar, ligar o Pages, conferir o CI em MySQL, WhatsApp e SMS, e-mail real, celular físico); `tools/conferir-publicacao.sh`; `tests/e2e/site.spec.ts`.
- **Resultado:** a página abre com o mapa do salão à noite na primeira dobra, e o controle de horário reproduz uma noite gravada do produto: as velas acendem e apagam, a fila anda. Abaixo, a reserva no celular, a comanda da fila e o turno, com prints e vídeo reais. Sem JavaScript e com `prefers-reduced-motion` tudo continua legível. A página não mostra obra: traz um link curto para os limites conhecidos, que ficam no README. O repositório tem tudo o que o programa pede e nada com caminho do Mac ou nome do dono.
- **Prova:** `SALAO env E2E_PORT=4373 npm run e2e -- site && TELA node tools/midia/video.mjs && sh tools/conferir-publicacao.sh` (que confere: arquivos de comunidade e licença presentes, YAML dos workflows válido, nenhum caminho do Mac, usuário ou nome do dono em arquivo ou em `git log`, `site/` sem pedido a outro domínio, mídia existente e com tamanho maior que zero), mais a página olhada em 375, 768 e 1440 px.
- **Critérios:** 43, 44.

### T9: QA com prints e vídeo reais

- **Papel, modelo, effort:** qa, opus, high. **Depende de:** T7, T8.
- **Arquivos:** `docs/validacao.md` (final: critério, comando, saída ou evidência, data), `docs/evidencias/**` (prints de todas as telas em 375, 768 e 1440 px e o vídeo), `site/media/**` (regravados da versão final), `docs/revisao.md` (laudo: aprovado, bloqueia ou não testado, por critério e por item do padrão de design). Correção pequena entra com teste; o resto volta para a tarefa de origem, descrito no laudo.
- **Resultado:** alguém que não escreveu o código seguiu o README numa cópia limpa, rodou cada um dos 44 critérios, abriu cada tela por conta própria e olhou. Os prints e o vídeo são do produto rodando, gravados nesta tarefa. O laudo diz o que passou, o que bloqueia e o que ficou sem teste (MySQL até o CI rodar, celular físico, e-mail real, WhatsApp e SMS). Nada sobrou rodando.
- **Prova:** `PESADO composer check && PESADO composer check:pg && PESADO composer corrida && PESADO composer corrida:pg && PESADO php artisan seatline:wait-benchmark && SALAO npm run e2e && PESADO sh tools/conferir-instalacao.sh && TELA node tools/midia/prints.mjs todos && TELA node tools/midia/video.mjs && sh tools/conferir-publicacao.sh && python3 ../programa/bin/faxina`
- **Critérios:** todos, de 1 a 44.

## Riscos

1. **`csp_safe` do Livewire com o arrastar do editor.** O modo seguro restringe expressões do Alpine. Saída: lógica em `resources/js`, registrada com `Alpine.data`. A T1 liga a CSP para o risco aparecer cedo.
2. **MySQL não roda neste Mac.** A chave única e o tratamento de impasse só são provados lá quando o CI rodar, depois da publicação.
3. **A estimativa depende de a noite parecer com o histórico.** Medido no protótipo: 79% de acerto no ritmo igual, 73% com a noite 15% mais lenta. O produto mede o acerto real e mostra à casa; se cair, o limite do critério 25 acusa.
4. **Mapa com 60 mesas em 375 px.** Pode ficar ilegível. Saída prevista: a lista é a visão principal no celular e o mapa amplia ao toque. A T2 confere com 60 mesas.
5. **Agendador parado em produção.** Chamadas e atrasos deixam de mudar de estado. O painel avisa; o README explica o cron.
6. **Consulta a cada 10 s com muita gente na fila.** 200 clientes são 20 requisições por segundo de leitura com cache. Não medido; a T7 mede e registra.
7. **Bloqueio criado no mesmo instante de uma reserva** (PostgreSQL e MySQL) pode deixar a reserva passar. Limite conhecido, coberto pela lista de reservas do período.
8. **Relógio de demonstração.** Deslocar o relógio da aplicação pode vazar para produção. Saída: ignorado em `APP_ENV=production`, com teste.

## Depende do dono

- Publicar em `edsuuu/seatline` e ligar o GitHub Pages; só então o CI roda e o MySQL é conferido.
- WhatsApp e SMS: conta e credenciais.
- Servidor de e-mail real para conferir a entrega fora do mailer `log`.
- Conferir num celular físico.

## Checklist do pronto

- [ ] Os 44 critérios com comando e saída em `docs/validacao.md`.
- [ ] `composer corrida` e `composer corrida:pg` passam, e a contraprova falha quando deve.
- [ ] Benchmark da espera dentro dos limites, com a saída registrada.
- [ ] Prints de todas as telas em 375, 768 e 1440 px, olhados, em `docs/evidencias/`.
- [ ] Vídeo e prints de `site/` gravados do produto rodando.
- [ ] Laudo de quem não escreveu o código em `docs/revisao.md`.
- [ ] README com instalação, cron do agendador e limites conhecidos; versão curta em inglês.
- [ ] Nenhum caminho do Mac, usuário ou nome do dono em arquivo, print, vídeo ou commit.
- [ ] Nenhum processo, navegador ou pasta temporária sobrando (`../programa/bin/faxina`).
