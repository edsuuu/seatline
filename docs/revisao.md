# Revisão final

Laudo da etapa 5, em 26/12/2026, sobre o commit `d108100` da `work/build`. Comandos, saídas e a tabela dos 50 critérios estão em `docs/validacao.md`.

**Atualização, 26/12/2026.** Uma revisão de fora reprovou o commit `34b2f91`: mesa com grupo sentado sumia do salão depois do fechamento, e nenhuma tela a liberava. Foi corrigido até o commit `b5c4681`, junto com a chamada da fila que atravessa o fechamento, os botões por cima da planta no celular e o gatilho do CI. O motivo de cada escolha está em `docs/decisoes.md`. Depois da aprovação entraram os ajustes até o commit `ca7cab3`, listados lá em "Ajustes antes da publicação".

**Veredito: pronto para publicar.** Os 50 critérios passam e nada bloqueia. A ordem da publicação e o que só o dono pode testar estão em `docs/owner-steps.md`.

Quem revisou não escreveu o produto, que é das etapas 1 a 4. A página e o repositório foram feitos nesta mesma etapa, então o olhar de fora sobre eles ainda falta.

## Por critério

| Critérios | Assunto | Estado | Prova principal |
|---|---|---|---|
| 1 a 3 | instalar | passou | `seatline:verify-install`; seção "Instalar" do README seguida numa cópia limpa em produção |
| 4 a 10 | reservar | passou | `composer check`; `booking.spec.ts` |
| 11 a 20 | nunca a mesma mesa duas vezes | passou | `composer race` nos três bancos; a contraprova sem a chave única continua falhando como deve |
| 21 a 24 | planta e junção | passou | `FloorEditorTest`; `floor.spec.ts` |
| 25 a 34 | fila | passou | `WaitlistTest`; `waitlist.spec.ts`; `seatline:wait-benchmark` com 76%, 73% e 78% |
| 35 a 41 | turno | passou | `TickTest`, `NoticeTest`, `ShiftBoardTest`; `journey.spec.ts` |
| 42 a 45 | acesso e dados | passou | `StaffAccessTest`, `PruneTest`, `ScreensTest` |
| 46 a 48 | telas | passou | `layout.spec.ts` nos três navegadores; tabela da ficha abaixo |
| 49 | página do projeto | passou | `site.spec.ts` nos três navegadores; `SitePageTest` |
| 50 | repositório | passou | `seatline:verify-release` |

## Bloqueia

Nada.

## Não testado

- **Celular físico**: dedo, câmera, tela bloqueada e leitor de tela.
- **E-mail real**: os avisos foram entregues ao correio de teste.
- **WhatsApp e SMS**: fora da v1; dependem de conta do dono.
- **Página publicada**: o `pages.yml` rodou depois deste laudo (execução [51934431728](https://github.com/edsuuu/seatline/actions/runs/51934431728)) e a página responde 200; ninguém a abriu em navegador pelo endereço público.
- **Casa de verdade**: a estimativa só foi medida em noites simuladas.

## Tela ao lado da ficha

Ficha da seção "Desenho" de `docs/arquitetura.md`. Os prints são do run 51922198872; os de 320 e 375 px do salão e da página, do run 51926473499; os do salão em 375 px e na faixa de 768 px com a fila de três, do run 51930813403.

| Item da ficha | Produto | Página | Prints |
|---|---|---|---|
| planta em tela cheia, à noite | confere | confere, na primeira dobra | `evidencias/design/salao-fila-vazia-1440-dark.png`, `evidencias/site/1440-dark-fold.png` |
| fila na porta, à esquerda | confere; abaixo de 1024 px vira gaveta | confere | `evidencias/design/salao-fila-40-1440-dark.png`, `evidencias/design/salao-fila-40-375-dark.png` |
| relógio da noite embaixo, passo de 10 min | confere, com as reservas presas nele | confere, de 19h a 23h30 | `evidencias/site/1440-light-1900.png`, `evidencias/site/1440-light-2330.png` |
| arrastar o relógio acende e apaga mesas | confere | confere, com a noite gravada | `evidencias/turn.webm` |
| navegação | cartão de menu com as três vistas; faixa no alto abaixo de 1280 px | a legenda da planta leva às seções | `evidencias/design/relatorio-1440-light.png`, `evidencias/site/375-dark-fold.png` |
| Bodoni Moda 44 px no cartão, 22 px nos títulos | **difere**: o nome da casa tem 38 px no menu largo, para "Lamparim" caber; a posição na fila passa de 44 px por pedido do plano | confere | `evidencias/design/fila-esperando-375-dark.png` |
| seis papéis de cor, nos dois temas | confere; contraste medido pelo axe | confere | todos |
| mesa com contorno de latão de 1,5 px, sem sombra | confere; as cadeiras são acréscimo | confere | `evidencias/design/salao-fila-3-1440-light.png` |
| estado com sinal além da cor | confere: ícone, texto e contorno | confere | `evidencias/design/salao-mesa-chamada-768-dark.png` |
| tocar na mesa troca a porta pela ficha da mesa | confere | não se aplica | `evidencias/design/salao-mesa-chamada-768-dark.png` |
| juntar mesas arrastando ou por "juntar com..." na ficha da mesa | **difere**: a junção é criada no editor da planta, como manda o critério 22 | não se aplica | |
| seções Reserva, Fila de espera, A mesa vira, Relatório da noite | não se aplica | confere, nessa ordem | `evidencias/site/1440-dark-full.png`, `evidencias/site/375-light-full.png` |
| fechamento com o salão vazio às 23h30 e o relatório | não se aplica | confere, com os números da noite gravada | `evidencias/site/1440-dark-full.png` |
| sem JavaScript e com menos movimento | posição e botão de atualizar continuam | tudo legível; o relógio fica parado em 21h10 | `evidencias/site/1440-without-js.png`, `evidencias/site/375-without-js.png` |

## Corrigido nesta revisão

- Nome longo partia no meio da palavra em Reservas, em 768 e em 320 px. O teste de tela agora reprova isso em qualquer tela.
- "Voltar para a porta" quebrava em três linhas no celular.
- O 4 da Bodoni parecia 1 em letra pequena, na página do projeto.
- O relatório de 1440 px ficava ilegível no celular, na página; lá entra o print de celular.
- "2 pessoas" quebrava em duas linhas em Reservas, e o menu largo não ocupava o cartão.

## Fica para depois

Nada disto bloqueia.

- Quem ainda esperava na fila quando a casa fecha some do painel, mas a página dele continua dizendo que espera. Encerrar essas entradas é regra nova: decisão do dono.
- No computador, a reserva e a fila com a casa fechada deixam muita área vazia embaixo.
- Na página do projeto, o botão de tema diz sempre "Tema claro", ligado ou não. No produto o texto muda.
- O campo de data segue o idioma do navegador. Num navegador em inglês, aparece mês antes do dia; por isso alguns prints mostram 11/13/2026.
- O Livewire às vezes deixa no console do Firefox e do WebKit o aviso de uma consulta cancelada. Não muda nada na tela.
