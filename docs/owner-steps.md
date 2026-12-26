# O que só o dono pode fazer

Nada disto foi feito pelas etapas de trabalho. A branch pronta é a `work/build`; a `main` não foi tocada.

## 1. Conferir a visibilidade do repositório

O pedido falava em repositório privado por enquanto, mas o GitHub registra que ele ficou público em 25/12/2026, antes da primeira etapa. Ninguém mudou isso aqui. Nenhum commit tem segredo, caminho de máquina ou nome do dono (`php artisan seatline:verify-release`). Se era para estar fechado, a troca é em Settings, General, Danger Zone.

## 2. Publicar

1. Abra o PR da `work/build` para a `main` e confira o CI verde.
2. Junte.
3. Em Settings, Pages, escolha **GitHub Actions** como origem.
4. Rode o workflow `pages` na aba Actions. Ele também roda sozinho quando `site/` muda na `main`.
5. Abra a página publicada num celular e no computador, nos dois temas, e arraste o relógio.
6. Em Settings, Code security, ligue **Private vulnerability reporting**. `SECURITY.md` e o código de conduta apontam para lá.
7. Crie as issues de `docs/first-issues.md`.

O `ci.yml` roda em push da `work/build` e da `main`, em todo PR e à mão, menos quando só `docs/` mudou. Se o repositório for fechado, isso gasta minutos da conta: para gastar menos, tire `pull_request` do gatilho.

## 3. E-mail de verdade

1. No `.env`, `MAIL_MAILER=smtp` e os dados do servidor.
2. Faça uma reserva com um e-mail seu. Em até um minuto a confirmação chega, e em **Avisos** ela aparece como enviada.
3. Pare o servidor de e-mail, faça outra e veja o aviso falhar e ser tentado de novo.

## 4. Celular físico

Num iPhone e num Android, pelo Wi-Fi:

1. leia o código do cartaz da porta com a câmera e entre na fila;
2. bloqueie a tela, chame o grupo pelo painel, desbloqueie: a página tem de mostrar a mesa pronta;
3. arraste a planta e o relógio da noite com o dedo;
4. mova uma mesa no editor com o dedo;
5. percorra a reserva com o leitor de tela ligado.

## 5. WhatsApp e SMS

Ficaram fora da v1: precisam de conta, credencial e, no WhatsApp, mensagem aprovada. O lugar para entrar é `app/Services/Notices/NoticeService.php`, que já cuida das novas tentativas e de nunca entregar o mesmo aviso duas vezes.

## 6. Numa casa de verdade

A estimativa só foi medida em noites simuladas. Depois de algumas semanas, o Relatório diz quantas esperas caíram na faixa. Abaixo de 65%, vale abrir uma issue com o número de casos.
