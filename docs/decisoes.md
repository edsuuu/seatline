# seatline: decisões

As decisões de arquitetura, com alternativa e motivo, estão em `docs/arquitetura.md`. Aqui fica o que foi decidido sem perguntar, o que a revisão do plano mudou e o que foi ou não conferido. Cada tarefa escreve no próprio arquivo, `docs/decisions/T<n>.md`.

## Planejamento (23/12/2026)

- **Regras da `style-edsu` que pedem pergunta antes.** Migrações: o pedido do dono autoriza as deste projeto novo. Commits: locais, na `main`, sem push. Testes unitários: fazem parte da prova pedida. Regra de negócio: as de `docs/objetivo.md` valem como decididas; fora delas, registrar no arquivo da tarefa.
- **Uma casa por instalação.** Várias unidades ficam fora da v1.
- **Casa de exemplo.** Nome inventado, a escolher pela T1, que confere que não coincide com restaurante ou marca conhecida. Clientes gerados, e-mails em `@example.test`, telefones impossíveis.
- **Permanência padrão**: 90 min (1 a 2 pessoas), 105 (3 a 4), 120 (5 a 6), 150 (7 ou mais). Configurável.
- **Tolerâncias padrão**: 15 min para a reserva, 10 min para a chamada da fila. Configuráveis, e uma não depende da outra.
- **Não comparecimento da reserva** automático por padrão, com ajuste para manual.
- **Cancelamento pelo link** até 60 min antes. Antecedência mínima da reserva: 60 min. Horizonte: 60 dias. Máximo pelo link: 8 pessoas. Tudo configurável. A reserva criada pela recepção não tem máximo nem antecedência.
- **Reservas ativas por contato**: 2, só para reserva feita pelo link.
- **Limites por endereço e por sessão**: os da tabela de `docs/arquitetura.md`, seção Segurança.
- **Retenção**: 90 dias, depois anonimiza e mantém as durações. A contagem de faltas de um contato cobre só esse prazo.
- **Junção**: de 2 a 4 mesas, cadastrada pelo gerente, com capacidade própria.
- **O sistema sugere o próximo da fila e não chama sozinho.** Quem chama é a recepção.
- **Fonte de título: Bodoni Moda**, como está na ficha de desenho (`docs/arquitetura.md`, seção "Desenho").
- **Modelos**: opus onde o erro custa caro (trava, estimativa, telas com o padrão de design do dono, QA); sonnet nos testes de ponta a ponta.

## Revisão do plano (24/12/2026)

A revisão reprovou o plano com 17 pontos que bloqueiam e 6 menores. Nenhum foi recusado por inteiro. O que cada um virou:

### Aceito como pedido

| Ponto da revisão | Onde ficou |
|---|---|
| Teste web fora da regra do dono (só 375, 768 e 1440 px; só Chrome) | critérios 46 e 47; `@axe-core/playwright` 4.14.1 na T1; matriz em `playwright.config.ts`; os três navegadores no CI (T8) |
| Identidade inventada, diferente da ficha | seção "Desenho" da arquitetura traz a ficha; critério 48; resultados de T2, T5, T6 e T8 reescritos; vista Relatório no critério 41 |
| Um tema só por área | os dois temas em todas as telas, escuro por padrão (critério 47, decisão 22) |
| Código com nome em português e ferramenta em `.mjs` e shell | `composer race`, `tests/Race`, `phpunit.race.xml`, `e2e/*.spec.ts`, `routes/staff.php`; ferramentas viraram comandos Artisan; prints e vídeo dentro do Playwright; regra nas Regras globais do plano |
| Suíte de navegador inteira neste Mac, encadeada | um arquivo de teste por vez, `--workers=1`, cada comando pesado separado; "pendente do CI" no critério 20, na T9 e no checklist |
| Segredo do link só como hash | `token_hash` para buscar e `token_encrypted` para remontar (critério 43, decisão 15) |
| Violação da `idempotency_key` tratada como mesa ocupada | regra de escrita 6; teste de 40 processos com a mesma chave na T1 |
| Mover insere antes de apagar e colide consigo mesma | regra de escrita 3; dois testes na T3 |
| Reserva de apoio da chamada sem ciclo fechado | regra de escrita 5; testes na T4; critério 32 |
| Sem como instalar em produção | `seatline:install` e `seatline:user` na T1; critério 3 |
| Sem tela para reserva por telefone | "criar reserva" no critério 35, na T3 (regra) e na T5 (tela) |
| Telas sem tarefa dona | T5 ficou com `app/Livewire/Booking/**` (critérios 6 e 10) e com as faltas do contato (36); o estado "chamada" foi para a T6; o plano ganhou a tabela "Cada critério tem dono" |
| Limite por endereço barra a fila na porta | limites novos na seção Segurança; critério 34; proxy confiável no README |
| Mesmo e-mail duas vezes; 5 tentativas em 5 minutos | regra de escrita 9; intervalos de 1, 5, 15 e 60 min; prazo de 5 s no SMTP |
| T1 e T5 grandes demais | PostgreSQL e mudança de relógio foram para a T3; relógio de demonstração para a T8; bloqueios, avisos e ajustes para a T6 |
| Posição da fila sem definição de "ativa" | `waiting` mais `called`, por `id` (critério 30) |
| Conferência de publicação gravaria o nome do dono | `seatline:verify-release` lê usuário e nome na hora |
| `style-src-attr 'unsafe-inline'` sem necessidade | exceção retirada; mesas posicionadas por atributo do SVG (decisão 18) |
| Lucide sem versão e protótipo indo ao repositório público | `lucide-static` 1.96.0 na T1; a T4 apaga o código de `docs/prototype/` e deixa o README |

### Aceito de outro jeito

- **Dois grupos sentados na mesma mesa.** A revisão pede a trava no banco em sentar, chamar e sentar sem reserva. Sentar e sentar sem reserva tomam `dining_tables.seated_reservation_id` por `UPDATE` condicional, como pedido. Chamar só confere a coluna, dentro da transação, e não a preenche: grupo chamado ainda não está sentado, e a coluna é o que a planta mostra como ocupada. Não sobra brecha: a coluna só é preenchida por quem tem o quarto atual da mesa, e esse quarto colide com o da chamada pela chave única.
- **Trava nas operações sobre reserva existente.** Aceita, com uma coluna a mais: `reservations.revision`. O `UPDATE` que só "toca" a linha precisa mudar algum valor, porque o MySQL conta zero linhas afetadas quando nada muda, e a operação desistiria sem motivo.
- **Trava do limite por contato.** A revisão pede trava; ficou a trava da casa (regra de escrita 7), a mesma que protege o bloqueio, e não uma linha por contato. Motivo: uma casa cria poucas reservas por minuto, e a trava dispensa mais uma tabela e um contador para manter. O teto e a saída estão na decisão 14.
- **Anonimização dos avisos.** A revisão pede que o prune limpe destinatário, assunto, corpo e erro de `notices`. Em vez de limpar depois, a tabela deixou de guardar esses campos: o texto é montado da reserva na entrega e na tela. O prune limpa só `last_error`, que já guarda apenas a classe da exceção. `contact_hash` virou HMAC, como pedido.
- **Impasse.** A revisão pede repetir em 40P01, 40001 e 1213. Ficou `DB::transaction($callback, 3)`, do próprio Laravel, que já repete nesses casos, em vez de tratamento escrito à mão. O teste de troca cruzada da T3 confere.
- **PostgreSQL local sem Node.** A revisão aponta ferramenta em `.mjs`; o lançador do PostgreSQL também era. Virou o comando `seatline:with-postgres`, que chama os binários que o pacote `embedded-postgres` traz. Não foi executado nesta etapa; a saída, se não funcionar, está na decisão 17.

### Mantido, com motivo

- **Nomes dos documentos de trabalho em português**: `docs/objetivo.md`, `arquitetura.md`, `plano.md`, `decisoes.md`, `validacao.md`, `revisao.md` e `docs/evidencias/`. Cada etapa do trabalho lê esses caminhos pelo nome. Todo arquivo que o projeto cria por conta própria tem nome em inglês: `docs/decisions/`, `docs/prototype/`, `docs/first-issues.md`, `docs/owner-steps.md`, `docs/test-checklist.html`, e os arquivos dentro de `docs/evidencias/`.
- **`PESADO`, `SALAO` e `TELA`** são abreviações do plano para as filas da máquina de trabalho, não nomes de código.
- **JavaScript no navegador** (`resources/js`, `site/`) e o `vite.config.js` fazem parte de uma aplicação Laravel com Livewire; a regra de uma linguagem vale para ferramenta.

## Conferido e não conferido

- Conferido por execução, em 23/12/2026: a chave única com 40 processos, 3 rodadas, em SQLite 3.54 e PostgreSQL 18.7, com junção, meia-noite e relógio voltando; a faixa de espera por sorteio em noites simuladas. Ver `docs/prototype/README.md`.
- Conferido nos registros em 23/12/2026: versões de Laravel, Livewire, Pint, Pest, Larastan, bacon-qr-code (Packagist) e de Tailwind, Vite, laravel-vite-plugin, Playwright, embedded-postgres, Bodoni Moda (npm).
- Conferido no registro do npm em 24/12/2026: `@axe-core/playwright` 4.14.1 (MPL-2.0), `lucide-static` 1.96.0 (ISC), `@playwright/test` 1.66.1; o pacote `@embedded-postgres/darwin-arm64` 18.7.0-beta.19 traz `native/bin/initdb`, `pg_ctl` e `postgres`.
- Conferido por leitura do pacote instalado em outro projeto desta máquina: Livewire 4.4.13 tem `make_command.type = class`, `csp_safe` e `wire:poll`; o Laravel 13 aceita `busy_timeout`, `journal_mode` e `transaction_mode` na conexão SQLite.
- Conferido nesta máquina, em 23/12/2026: PHP 8.4.20 com `pdo_sqlite`, `pdo_pgsql` e `pdo_mysql`; Chrome instalado; `ffmpeg` 8.1 com `libx264` e `libvpx-vp9`; Docker instalado, mas com o serviço parado; nenhum navegador do Playwright baixado.
- A revisão de 24/12/2026 foi só de texto: nada foi compilado, instalado nem executado, a pedido do dono (Mac quente).
- Não conferido: MySQL; Firefox e WebKit; os binários do PostgreSQL chamados direto pelo PHP; que `DB::transaction` repete nos três códigos de impasse; `csp_safe` com o arrastar do editor e sem exceção de estilo; planta com 60 mesas em 320 px; a trava da casa com 40 processos em PostgreSQL; consulta a cada 10 s com muita gente; entrega de e-mail fora do mailer `log`; celular físico; a estimativa com dados reais de uma casa.

## Divisão em etapas (25/12/2026)

O repositório só tem `docs/`: nenhuma tarefa do plano começou. As nove tarefas viram cinco etapas em sequência, sem trabalho paralelo: E1 = T1 mais o CI da branch; E2 = T3 e T4; E3 = T2 e T5; E4 = T6 e T7; E5 = T8 e T9. O conteúdo de cada tarefa continua o de `docs/plano.md`. O que muda, porque as regras do dono mudaram depois do plano:

- **Nenhum navegador neste Mac.** Opções: Chrome local um arquivo por vez (plano) ou tudo no GitHub Actions. Fica o Actions, por ordem do dono (o Mac travou duas vezes). O projeto `local` do Playwright, `npm run e2e:one` e os prefixos `SALAO` e `TELA` deixam de existir. `npm run e2e` e `npm run shots` só rodam no workflow; aqui ninguém roda `playwright install`.
- **CI nasce na E1, não na T8.** O repositório já existe e a branch `work/build` pode ser enviada. O workflow `ci.yml` roda no push dessa branch: estilo, análise, testes e corrida em SQLite, PostgreSQL e MySQL; Playwright em Chromium, Firefox e WebKit; prints como artefato. Com isso MySQL, os dois navegadores que faltavam e o `csp_safe` com arrastar deixam de ser "pendente do CI" e são provados etapa a etapa. Minutos são limitados: um envio por etapa, dois no máximo.
- **PostgreSQL local.** Opções: `seatline:with-postgres` com os binários do `embedded-postgres` ou só o CI. Fica o CI como prova (`check:pg` e `race:pg` rodam no job `test-postgres`). O comando local continua no plano como apoio de depuração da E2: uma tentativa; se os binários não subirem pelo PHP, não se insiste e fica registrado.
- **Fila do Mac.** Os comandos pesados rodam um por vez, no lugar de até três.
- **Vídeo.** Opções: quadros pelo CDP montados com `ffmpeg` (plano) ou a gravação do próprio Playwright (`recordVideo`, WebM). Fica a do Playwright: roda no Actions sem instalar nada e é menos código.
- **Prints.** Saem do job de mídia do workflow, são baixados para uma pasta de `mktemp`, olhados um a um, e só os escolhidos entram em `docs/evidencias/design/` e em `site/media/`.
- **Commits e branch.** Na `work/build`, com push só dela, sem PR e sem deploy. `pages.yml` é escrito com gatilho só na `main` e não é executado.

Divergências que ficam para quem executa conferir, sem mudar regra por conta própria: a ficha de desenho pede o relógio da noite com passo de 10 min e o plano trabalha em quartos de hora (15 min); a ficha põe a ficha da mesa na coluna da porta e o plano fala em cartão de menu sobre a planta. Vale a ficha na tela; a reserva continua em quartos de hora. Registrar em `docs/decisions/T2.md` o que for feito.

## Etapa final (26/12/2026)

As decisões da página, do repositório e da revisão estão em `docs/decisions/T8.md`; o laudo, em `docs/revisao.md`. O repositório é público, por decisão do dono.

## Correções da revisão de fora (26/12/2026)

- **O salão mostra quem está nele, não só o dia de serviço.** `ShiftBoardService::board()` traz as reservas do dia mais as que têm mesa tomada ou o quarto de agora, de qualquer dia. A lista de Reservas continua só com o dia pedido; nela, o grupo ainda na mesa leva à mesa mesmo quando o dia já virou.
- **Sentar recusa só reserva de dia futuro.** A revisão pedia dispensar a conferência de dia para a chamada da fila. A recusa existe para não sentar hoje a reserva de amanhã, então passou a comparar "depois de hoje". Vale para a chamada e para a reserva atrasada da noite que acabou de fechar, que o salão agora mostra com o botão Sentar. O limite continua sendo o fim da permanência.
- **Chamada vale até a tolerância acabar.** A fila do painel, a contagem da porta e a posição usam a mesma regra (`WaitlistEntry::inLine`), sem filtro de dia para quem foi chamado. O aviso de quem não veio também deixou de olhar o dia: valem os últimos 10 minutos. A estimativa também conta a mesa dessa chamada.
- **Atraso longo em horas.** Mesa esquecida aberta mostra "+18h31", não "+1111 min".
- **Botões de andar pela planta.** Opções: na linha "Na porta" ou numa faixa embaixo da planta. Na linha não cabem em 320 px ao lado da contagem. Ficou a faixa, que some com a gaveta ou a ficha aberta. A página do projeto tinha o mesmo defeito e recebeu a mesma faixa.
- **CI na `main` e em PR.** Repositório público não gasta minutos.
- **Visibilidade do repositório.** Público, autorizado pelo dono em 26/12/2026.
- **Nenhuma migration nova.**

## Ajustes antes da publicação (26/12/2026)

- **Trocar a senha encerra as sessões.** `authenticateSessions()` entra no grupo `web`, que também atende as chamadas do Livewire: a tela aberta volta para a entrada na consulta seguinte, em até 5 s no salão.
- **Falta automática com a mesa ocupada.** Opções: só esperar o outro grupo sair, ou contar a tolerância a partir da saída dele. Ficou a segunda. Na primeira, quem espera em pé viraria falta na passada seguinte, menos de um minuto depois de a mesa vagar. Conta a mesa que a reserva tem agora, não a de antes de uma mudança. Teto: se ninguém libera a mesa, a reserva fica atrasada até a recepção resolver.
- **Mover e mudar pessoas na lista de Reservas.** O botão "Alterar" abre os mesmos dois formulários da ficha da mesa logo abaixo da linha. Aparece em quem ainda vai chegar e cuja permanência não acabou, em qualquer dia. A resposta aparece junto dos formulários, porque o alto da página pode estar longe.
- **Aviso do salão no celular.** Abaixo de 768 px vira uma linha: o texto, se é um só, ou a contagem. Aberto, passa por cima da planta. A altura mínima da planta subiu de 8 para 15,5 rem, com teto de 39% da tela, e a gaveta e a ficha rolam no que sobra. O relógio cedeu 16 px, do vão vazio acima das marcas. De 768 px para cima os avisos continuam inteiros.
- **Documentos sem caminho de fora.** Os textos que apontavam para arquivos fora do repositório foram trocados pelo conteúdo. A ficha de desenho está em `docs/arquitetura.md`.
- **Nenhuma migration nem dependência nova.**
