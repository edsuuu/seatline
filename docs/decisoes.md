# seatline: decisões

As decisões de arquitetura, com alternativa e motivo, estão em `docs/arquitetura.md`. Aqui fica o que foi decidido sem perguntar e o que foi ou não conferido. Cada tarefa escreve no próprio arquivo, `docs/decisoes/T<n>.md`.

## Planejamento (23/12/2026)

- **Regras da `style-edsu` que pedem pergunta antes.** Migrações: o pedido do dono autoriza as deste projeto novo. Commits: locais, na `main`, sem push, como manda o programa. Testes unitários: fazem parte da prova pedida. Regra de negócio: as de `docs/objetivo.md` valem como decididas; fora delas, registrar no arquivo da tarefa.
- **Uma casa por instalação.** Várias unidades ficam fora da v1.
- **Casa de exemplo.** Nome inventado, a escolher pela T1, que confere que não coincide com restaurante ou marca conhecida. Clientes gerados, e-mails em `@example.test`, telefones impossíveis.
- **Permanência padrão**: 90 min (1 a 2 pessoas), 105 (3 a 4), 120 (5 a 6), 150 (7 ou mais). Configurável.
- **Tolerâncias padrão**: 15 min para a reserva, 10 min para a chamada da fila. Configuráveis.
- **Não comparecimento da reserva** automático por padrão, com ajuste para manual.
- **Cancelamento pelo link** até 60 min antes. Antecedência mínima da reserva: 60 min. Horizonte: 60 dias. Máximo pelo link: 8 pessoas. Tudo configurável.
- **Reservas ativas por contato**: 2. Tentativas por endereço: 10 por hora em reservar e em entrar na fila.
- **Retenção**: 90 dias, depois anonimiza e mantém as durações.
- **Junção**: de 2 a 4 mesas, cadastrada pelo gerente, com capacidade própria.
- **O sistema sugere o próximo da fila e não chama sozinho.** Quem chama é a recepção.
- **Painel só noturno, páginas do cliente só claras.** Sem troca de tema na v1.
- **Fonte de título: Bodoni Moda.** Fraunces, Archivo e Bricolage Grotesque já aparecem em outros projetos do programa.
- **Modelos**: opus onde o erro custa caro (trava, estimativa, telas com o padrão de design do dono, QA); sonnet nos testes de ponta a ponta.

## Conferido e não conferido

- Conferido por execução: a chave única com 40 processos, 3 rodadas, em SQLite 3.54 e PostgreSQL 18.7, com junção, meia-noite e relógio voltando; a faixa de espera por sorteio em noites simuladas. Ver `docs/prototipo/README.md`.
- Conferido nos registros em 23/12/2026: versões de Laravel, Livewire, Pint, Pest, Larastan, bacon-qr-code (Packagist) e de Tailwind, Vite, laravel-vite-plugin, Playwright, embedded-postgres, Bodoni Moda (npm).
- Conferido por leitura do pacote instalado em outro projeto desta máquina: Livewire 4.4.13 tem `make_command.type = class`, `csp_safe` e `wire:poll`; o Laravel 13 aceita `busy_timeout`, `journal_mode` e `transaction_mode` na conexão SQLite.
- Conferido nesta máquina: PHP 8.4.20 com `pdo_sqlite`, `pdo_pgsql` e `pdo_mysql`; Chrome instalado; `ffmpeg` 8.1 com `libx264` e `libvpx-vp9`; Docker instalado, mas com o serviço parado; nenhum navegador do Playwright baixado.
- Não conferido: MySQL; `csp_safe` com o arrastar do editor; mapa com 60 mesas em 375 px; consulta a cada 10 s com muita gente; entrega de e-mail fora do mailer `log`; celular físico; a estimativa com dados reais de uma casa.
