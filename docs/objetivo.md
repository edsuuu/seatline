# seatline: objetivo

Pedido do dono (23/12/2026): "Reservas e fila de espera para restaurantes". O pedido completo, com limites e direção visual, está em `../programa/pedidos/seatline.md` e vale mais que este documento.

## Para quem

- **Dono ou gerente** de um restaurante de uma casa só, de 10 a 60 mesas, que hoje anota reserva em caderno ou paga por reserva a um serviço de terceiros.
- **Recepção**, que no turno precisa saber quem chega, quem está sentado, que mesa libera e quem é o próximo da fila.
- **Cliente**, que reserva por um link sem criar conta, ou entra na fila na porta e acompanha pelo celular.
- **Quem instala**: uma pessoa que programa, seguindo o README, num servidor PHP comum.

## O que a pessoa consegue quando estiver pronto

- O cliente abre o link da casa, escolhe dia, horário e número de pessoas, confirma com nome e contato e recebe um link para ver ou cancelar.
- O gerente desenha o salão: põe as mesas no mapa, diz quantas pessoas cabem em cada uma e quais podem ser juntadas.
- O sistema escolhe a mesa (ou a junção) que serve e nunca entrega a mesma mesa a dois grupos no mesmo horário, nem com pedidos simultâneos, nem na virada do dia, nem na noite em que o relógio muda.
- Quem chega sem reserva entra na fila pelo QR da porta ou pela recepção e vê no celular a posição e uma faixa de espera ("25 a 40 min"), que se atualiza sozinha.
- A recepção chama o grupo, que vê "sua mesa está pronta" com o tempo de tolerância correndo. Quem não aparece vira não comparecimento e a mesa volta.
- A recepção vê o turno inteiro: mapa do salão, quem chega, quem atrasou, a fila e a linha do tempo de cada mesa.
- O gerente bloqueia datas e turnos em que a casa não abre.

## Critérios de aceite

Cada um é conferido com sim ou não. O comando ou a evidência de cada critério fica em `docs/validacao.md`.

### Instalar

1. Numa cópia limpa do repositório, `composer setup` seguido de `composer dev` deixa a casa de exemplo em `http://127.0.0.1:4370`, com a reserva pública em `/reservar` e o painel em `/painel` (acesso de exemplo impresso pelo comando). Conferido por `tools/conferir-instalacao.sh`, que faz isso numa pasta temporária.
2. A casa de exemplo é fictícia: nome inventado, clientes gerados, e-mails em `@example.test`, telefones impossíveis. Em `APP_ENV=production` o semeador de exemplo se recusa a rodar.

### Reservar

3. Em `/reservar`, escolher data e número de pessoas mostra os horários livres por turno. Horário lotado, fora do turno, no passado, antes da antecedência mínima ou em data bloqueada não aparece como livre. Dia sem vaga mostra isso por escrito.
4. Confirmar com nome e e-mail ou telefone cria a reserva e leva à página dela, num link secreto. O aviso de confirmação fica registrado em Avisos e, com e-mail informado, é entregue ao servidor de e-mail configurado.
5. Pelo link, o cliente cancela até o prazo configurado. As mesas voltam a ficar livres no mesmo instante e o horário reaparece em `/reservar`.
6. Grupo acima do máximo para reserva pelo link recebe a orientação de falar com a casa, sem formulário quebrado.
7. Enviado direto ao servidor, sem passar pela tela: horário fora do turno, no passado, número de pessoas inválido ou data bloqueada é recusado e nada é gravado.
8. O mesmo envio repetido (duplo toque, reenvio do navegador) resulta em uma reserva só.
9. O mesmo contato não passa do limite de reservas ativas, e o mesmo endereço não passa do limite de tentativas por hora. Os dois limites são configuráveis e a recusa explica o motivo.

### Nunca a mesma mesa duas vezes

10. A garantia está no banco: `table_slots` tem chave única em (mesa, quarto de hora). `composer corrida` larga 40 processos no mesmo instante e confere: mesma mesa e mesmo horário, 1 reserva; horários deslocados que se sobrepõem, nenhum par sobreposto; 6 mesas iguais e 40 pedidos de "qualquer mesa", 6 reservas em 6 mesas diferentes; junções que dividem uma mesa, nenhuma mesa em duas reservas; nenhuma reserva com parte dos quartos.
11. Contraprova: no mesmo teste, a versão que consulta e depois grava, sem a chave única, deixa passar mais de uma reserva. O teste falha se ela deixar de falhar.
12. Virada do dia: uma reserva das 23:30 com 2 horas ocupa a mesa até 01:30 do dia seguinte, pertence ao dia de serviço em que o turno abriu, e a visão do turno à 00:40 ainda mostra esse jantar.
13. Relógio voltando (teste com `America/New_York`, 01/11/2026): os dois "01:15" são oferecidos como horários diferentes, com a diferença escrita; duas reservas que se sobrepõem no tempo real são recusadas mesmo com horas locais que não se cruzam.
14. Relógio adiantando (teste com `America/New_York`, 14/03/2027, e `Europe/Lisbon`, 28/03/2027): horário que não existe não é oferecido, e a reserva ocupa a mesa pela duração real em minutos.
15. O resultado dos critérios 10 a 14 não muda com o fuso do processo PHP (`TZ=UTC`, `TZ=America/Sao_Paulo`, `TZ=Pacific/Auckland`).
16. Chamar da fila, sentar sem reserva e mover reserva passam pela mesma chave única: duas recepções disputando a mesma mesa no mesmo instante, uma consegue e a outra recebe "a mesa acabou de ser ocupada".
17. `composer check` e `composer corrida` passam em SQLite e em PostgreSQL (`composer corrida:pg`, `composer check:pg`). MySQL roda no CI e só é dado como provado depois que o CI rodar.

### Mapa e junção

18. No editor do mapa, o gerente cria mesa, escolhe forma e lugares, e posiciona arrastando com mouse, com o dedo ou pelo teclado. O que foi salvo é o que o turno mostra.
19. Selecionar de 2 a 4 mesas e juntar cria uma junção com capacidade própria. A escolha da mesa prefere mesa única a junção e, entre as que servem, a de menor sobra. Um grupo de 7 numa casa sem mesa de 7 só recebe horário quando há junção livre.
20. Desativar mesa ou junção com reservas futuras mostra a lista das reservas afetadas e pede decisão. Nada é apagado em silêncio.
21. No mapa do turno, cada mesa mostra o estado em texto e ícone, não só em cor: livre, reservada às HH:MM, ocupada há N min, chamada, atrasada, bloqueada. Mesas juntas aparecem ligadas. O controle de horário mostra o salão em qualquer quarto de hora do turno.

### Fila

22. O cliente entra na fila pelo QR da porta, com nome e número de pessoas, sem conta. A recepção também inclui um grupo e mostra o QR do link dele.
23. A página do cliente, em 375 px, mostra posição e faixa de espera e se atualiza sozinha em até 15 s. Sem JavaScript, mostra o estado do momento e um botão de atualizar.
24. A espera é sempre uma faixa, nunca um número só, arredondada para fora de 5 em 5 min, e nunca com o teto no passado. Com menos de 30 permanências medidas no tamanho do grupo, a página diz que é uma estimativa inicial.
25. `php artisan seatline:wait-benchmark` simula noites com semente fixa e confere: com a noite no ritmo do histórico, pelo menos 75% das esperas reais caem dentro da faixa mostrada na entrada e no máximo 20% passam do teto; com a noite 15% mais lenta ou mais rápida, pelo menos 65% caem dentro. O número único "posição × giro médio" entra na saída como comparação.
26. Cada entrada guarda a faixa que foi mostrada e a espera real. O painel mostra a porcentagem de acerto dos últimos 30 dias, com o número de casos.
27. A posição de quem espera nunca aumenta. Um grupo menor pode ser chamado antes de um maior, e a página explica isso.
28. Chamar reserva a mesa para o grupo pela tolerância. A página do cliente muda para "sua mesa está pronta" com a contagem, e o aviso por e-mail sai se houver e-mail.
29. Tolerância da chamada vencida: a entrada vira não comparecimento, a mesa é liberada e o painel sugere o próximo. O sistema não chama ninguém sozinho.
30. O cliente sai da fila pelo link, e a posição dos outros diminui.

### Turno

31. A visão do turno reúne mapa, quem chega, quem atrasou, quem está sentado, a fila e a linha do tempo por mesa. Ações: sentar, liberar mesa, mover de mesa, mudar número de pessoas, cancelar, marcar não comparecimento, sentar grupo sem reserva.
32. Reserva sem chegada: depois do horário aparece como atrasada; vencida a tolerância, vira não comparecimento e libera a mesa (automático ou manual, configurável). A próxima reserva do mesmo contato mostra quantas faltas ele tem.
33. Grupo que fica além do previsto continua segurando a mesa enquanto ela estiver livre. Quando isso colide com a reserva seguinte, o painel avisa antes do horário e oferece mover a reserva para outra mesa livre.
34. Bloqueio por data ou por turno: o período some da reserva pública. Ao criar o bloqueio, as reservas que já existem no período são listadas para a recepção resolver.
35. Avisos: lista com destinatário, texto e estado (enviado, falhou, só link). Falha de envio não derruba a reserva; o aviso é reenviado até 5 vezes e pode ser reenviado à mão.
36. Se o relógio do sistema (`seatline:tick`) parar por mais de 3 min, o painel mostra o aviso com o horário da última passada.

### Acesso e dados

37. `/painel` exige entrada. Recepção opera o turno; só gerente altera mapa, turnos, bloqueios e ajustes (a recepção recebe 403). Entrada errada repetida é limitada.
38. Links de cliente usam segredo aleatório de pelo menos 128 bits, guardado como hash. Segredo errado responde 404 igual ao de página inexistente. Essas páginas levam `noindex` e não vazam o link por `Referer`.
39. Nome, e-mail e telefone de cliente não aparecem nos logs. `seatline:prune` anonimiza reservas e entradas de fila mais antigas que o prazo configurado (90 dias por padrão) e mantém as durações, que alimentam a estimativa.
40. Nenhuma tela usa script inline; o teste de navegador falha com qualquer violação de CSP ou erro de script no console.

### Telas

41. Em 375, 768 e 1440 px: sem rolagem horizontal, sem texto cortado, sem sobreposição. Cada tela tem os estados vazio, carregando, erro, sucesso, texto longo e muitos dados. Prints em `docs/evidencias/design/`.
42. Contraste AA, uso completo por teclado (inclusive mapa e editor) e `prefers-reduced-motion` respeitado.

### Repositório e página

43. `site/` abre sem build, mostra o mapa do salão à noite na primeira dobra, com dados gravados do produto rodando, e traz prints e vídeo reais. Sem JavaScript, todo o conteúdo continua legível.
44. O repositório tem licença MIT, guia de contribuição, código de conduta, política de segurança, modelos de issue e PR, CI (SQLite, PostgreSQL e MySQL), lista de primeiras tarefas, `README.md` e `README.en.md`. Nenhum arquivo, print, vídeo ou commit traz caminho do Mac, usuário ou nome do dono.

## Fora da v1

- WhatsApp e SMS. Dependem de conta e credenciais do dono; a v1 avisa por e-mail e por link com QR.
- Sinal ou pagamento de reserva, taxa de não comparecimento.
- Mais de uma casa por instalação.
- Lembrete automático antes da reserva e lista de espera para horário lotado.
- Cadastro de cliente, histórico de preferências, fidelidade.
- Integração com Google, iFood ou outro agregador; exportar para agenda.
- Planta com paredes livres: a v1 tem mesas e elementos retangulares com rótulo.
- Atualização por websocket; a v1 atualiza por consulta a cada poucos segundos.
- Relatórios além do acerto da estimativa e da contagem de faltas.
- Outros idiomas na interface (só português do Brasil), tema claro no painel e tema escuro na reserva pública.
- CAPTCHA. O abuso é contido por limites por contato e por endereço; é limite conhecido.
- Aplicativo nativo.

## Depende do dono ou de terceiros

- Publicar no GitHub e no GitHub Pages; o CI (e com ele a prova em MySQL) só roda depois disso.
- Credenciais de WhatsApp, SMS e de um servidor de e-mail real.
- Conferir num celular físico. Neste Mac a conferência é por navegador em 375 px.
