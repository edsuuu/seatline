# O que só o dono pode fazer

O que falta depende de aparelho, conta ou restaurante de verdade. A visibilidade está resolvida: o repositório é público, com autorização do dono em 26/12/2026.

## Publicação

Não é pendência do dono. Conferido em 26/12/2026:

1. Feito: `work/build` está na `main`, com o CI verde ([51934431709](https://github.com/edsuuu/seatline/actions/runs/51934431709)).
2. Feito: Pages ligado, com origem **GitHub Actions** ([51934431728](https://github.com/edsuuu/seatline/actions/runs/51934431728)). O workflow `pages` roda sozinho quando `site/` muda na `main`, ou à mão na aba Actions.
3. Feito: **Private vulnerability reporting** ligado. `SECURITY.md` e o código de conduta apontam para lá.
4. Falta: criar as issues de `docs/first-issues.md`. O repositório não tem nenhuma.

O `ci.yml` roda em push da `work/build` e da `main`, em todo PR e à mão, menos quando só `docs/` mudou.

## 1. E-mail de verdade

1. No `.env`, `MAIL_MAILER=smtp` e os dados do servidor.
2. Faça uma reserva com um e-mail seu. Em até um minuto a confirmação chega, e em **Avisos** ela aparece como enviada.
3. Pare o servidor de e-mail, faça outra e veja o aviso falhar e ser tentado de novo.

## 2. Celular físico

Num iPhone e num Android, pelo Wi-Fi:

1. leia o código do cartaz da porta com a câmera e entre na fila;
2. bloqueie a tela, chame o grupo pelo painel, desbloqueie: a página tem de mostrar a mesa pronta;
3. arraste a planta e o relógio da noite com o dedo;
4. mova uma mesa no editor com o dedo;
5. percorra a reserva com o leitor de tela ligado;
6. abra a página publicada do projeto, nos dois temas, e arraste o relógio.

## 3. WhatsApp e SMS

Ficaram fora da v1: precisam de conta, credencial e, no WhatsApp, mensagem aprovada. O lugar para entrar é `app/Services/Notices/NoticeService.php`, que já cuida das novas tentativas e de nunca entregar o mesmo aviso duas vezes.

## 4. Numa casa de verdade

A estimativa só foi medida em noites simuladas. Depois de algumas semanas, o Relatório diz quantas esperas caíram na faixa. Abaixo de 65%, vale abrir uma issue com o número de casos.
