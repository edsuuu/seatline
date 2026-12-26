# seatline: objetivo

Pedido do dono (23/12/2026): "Reservas e fila de espera para restaurantes". Este documento traz o pedido inteiro já em critérios, com o que fica de fora. O desenho das telas está na seção "Desenho" de `docs/arquitetura.md`, chamada aqui de ficha de desenho.

## Para quem

- **Dono ou gerente** de um restaurante de uma casa só, de 10 a 60 mesas, que hoje anota reserva em caderno ou paga por reserva a um serviço de terceiros.
- **Recepção**, que no turno precisa saber quem chega, quem está sentado, que mesa libera e quem é o próximo da fila.
- **Cliente**, que reserva por um link sem criar conta, ou entra na fila na porta e acompanha pelo celular.
- **Quem instala**: uma pessoa que programa, seguindo o README, num servidor PHP comum.

## O que a pessoa consegue quando estiver pronto

- O cliente abre o link da casa, escolhe dia, horário e número de pessoas, confirma com nome e contato e recebe um link para ver ou cancelar.
- O gerente desenha o salão: põe as mesas na planta, diz quantas pessoas cabem em cada uma e quais podem ser juntadas.
- O sistema escolhe a mesa (ou a junção) que serve e nunca entrega a mesma mesa a dois grupos no mesmo horário, nem com pedidos simultâneos, nem na virada do dia, nem na noite em que o relógio muda.
- Quem chega sem reserva entra na fila pelo QR da porta ou pela recepção e vê no celular a posição e uma faixa de espera ("25 a 40 min"), que se atualiza sozinha.
- A recepção chama o grupo, que vê "sua mesa está pronta" com o tempo de tolerância correndo. Quem não aparece vira não comparecimento e a mesa volta.
- A recepção vê o turno inteiro na planta do salão: quem está sentado, quem chega, quem atrasou, a fila na porta e o relógio da noite com as reservas.
- A recepção anota a reserva feita por telefone, inclusive de grupo grande.
- O gerente bloqueia datas e turnos em que a casa não abre.

## Critérios de aceite

Cada um é conferido com sim ou não. O comando ou a evidência de cada critério fica em `docs/validacao.md`.

### Instalar

1. Numa cópia limpa do repositório, `composer setup` seguido de `composer dev` deixa a casa de exemplo em `http://127.0.0.1:4370`, com a reserva pública em `/reservar` e o painel em `/painel` (acesso de exemplo impresso pelo comando). Conferido por `php artisan seatline:verify-install`, que faz isso numa pasta temporária.
2. A casa de exemplo é fictícia: nome inventado, clientes gerados, e-mails em `@example.test`, telefones impossíveis. Em `APP_ENV=production` o semeador de exemplo se recusa a rodar.
3. Instalação de verdade: com o banco vazio e `APP_ENV=production`, `php artisan migrate --force` e `php artisan seatline:install` criam a casa (nome e fuso) e o primeiro gerente. A senha é digitada, nunca impressa nem gravada em log. Depois disso o gerente entra em `/painel`, e `/reservar` abre sem erro e diz por escrito que a casa ainda não abriu reservas. `php artisan seatline:user` cria os outros acessos e troca a senha, o que encerra as sessões abertas daquele acesso.

### Reservar

4. Em `/reservar`, escolher data e número de pessoas mostra os horários livres por turno. Horário lotado, fora do turno, no passado, antes da antecedência mínima ou em data bloqueada não aparece como livre. Dia sem vaga mostra isso por escrito.
5. Confirmar com nome e e-mail ou telefone cria a reserva e leva à página dela, num link secreto. O aviso de confirmação fica registrado em Avisos e, com e-mail informado, é entregue ao servidor de e-mail configurado.
6. Pelo link, o cliente cancela até o prazo configurado. As mesas voltam a ficar livres no mesmo instante e o horário reaparece em `/reservar`. Depois do prazo, a página explica e mostra o telefone da casa.
7. Grupo acima do máximo para reserva pelo link recebe a orientação de falar com a casa, sem formulário quebrado.
8. Enviado direto ao servidor, sem passar pela tela: horário fora do turno, no passado, número de pessoas inválido ou data bloqueada é recusado e nada é gravado.
9. O mesmo envio repetido (duplo toque, reenvio do navegador) resulta em uma reserva só, e os dois envios chegam à mesma página da reserva. Vale também para dois envios no mesmo instante.
10. O mesmo contato não passa do limite de reservas ativas, nem com dois pedidos no mesmo instante. O mesmo endereço não passa do limite de tentativas por hora. Os dois limites são configuráveis e a recusa explica o motivo na tela.

### Nunca a mesma mesa duas vezes

11. A garantia está no banco: `table_slots` tem chave única em (mesa, quarto de hora). `composer race` larga 40 processos no mesmo instante e confere: mesma mesa e mesmo horário, 1 reserva; horários deslocados que se sobrepõem, nenhum par sobreposto; 6 mesas iguais e 40 pedidos de "qualquer mesa", 6 reservas em 6 mesas diferentes; junções que dividem uma mesa, nenhuma mesa em duas reservas; nenhuma reserva com parte dos quartos.
12. Contraprova: no mesmo teste, a versão que consulta e depois grava, sem a chave única, deixa passar mais de uma reserva. O teste falha se ela deixar de falhar.
13. Virada do dia: uma reserva das 23:30 com 2 horas ocupa a mesa até 01:30 do dia seguinte, pertence ao dia de serviço em que o turno abriu, e o salão à 00:40 ainda mostra esse jantar.
14. Relógio voltando (teste com `America/New_York`, 01/11/2026): os dois "01:15" são oferecidos como horários diferentes, com a diferença escrita; duas reservas que se sobrepõem no tempo real são recusadas mesmo com horas locais que não se cruzam.
15. Relógio adiantando (teste com `America/New_York`, 14/03/2027, e `Europe/Lisbon`, 28/03/2027): horário que não existe não é oferecido, e a reserva ocupa a mesa pela duração real em minutos.
16. O resultado dos critérios 11 a 15 não muda com o fuso do processo PHP (`TZ=UTC`, `TZ=America/Sao_Paulo`, `TZ=Pacific/Auckland`).
17. Chamar da fila, sentar sem reserva e mover reserva passam pela mesma chave única: duas recepções disputando a mesma mesa no mesmo instante, uma consegue e a outra recebe "a mesa acabou de ser ocupada".
18. Nunca dois grupos sentados na mesma mesa. Sentar, chamar e sentar sem reserva recusam a mesa que ainda tem grupo sentado, com a mensagem "mesa 4 ainda ocupada: libere ou mova". Vale quando o tempo do grupo já acabou e quando o relógio do sistema está parado. Duas recepções sentando grupos na mesma mesa no mesmo instante: uma consegue.
19. Mexer numa reserva que já existe não deixa quarto solto. Mover contra cancelar, estender contra liberar e mover contra não comparecimento, no mesmo instante: no fim, nenhum quarto futuro pertence a reserva cancelada, concluída ou faltosa. Mudar o tamanho na mesma mesa, ou mover para uma junção que inclui a mesa atual, funciona com a mesa livre.
20. `composer check` e `composer race` passam em SQLite e em PostgreSQL (`composer check:pg`, `composer race:pg`) neste Mac. MySQL e a matriz completa de navegadores (critério 46) rodam no CI. Enquanto o CI não rodar, os dois ficam escritos como "pendente do CI", e o projeto só é dado como pronto com o CI verde.

### Planta e junção

21. No editor da planta, o gerente cria mesa, escolhe forma e lugares, e posiciona arrastando com mouse, com o dedo ou pelo teclado. O que foi salvo é o que o salão mostra.
22. Selecionar de 2 a 4 mesas e juntar cria uma junção com capacidade própria. A escolha da mesa prefere mesa única a junção e, entre as que servem, a de menor sobra. Um grupo de 7 numa casa sem mesa de 7 só recebe horário quando há junção livre.
23. Desativar mesa ou junção com reservas futuras mostra a lista das reservas afetadas e pede decisão. Nada é apagado em silêncio.
24. Na planta, cada mesa mostra o estado com um sinal além da cor (texto e ícone): livre, reservada às HH:MM, ocupada há N min, virando (passou do tempo previsto), chamada, atrasada, fora de uso. Mesas juntas aparecem ligadas. O relógio da noite mostra o salão em qualquer quarto de hora do turno.

### Fila

25. O cliente entra na fila pelo QR da porta, com nome e número de pessoas, sem conta. A recepção também inclui um grupo e mostra o QR do link dele.
26. A página do cliente, de 320 px para cima, mostra posição e faixa de espera e se atualiza sozinha em até 15 s. Sem JavaScript, mostra o estado do momento e um botão de atualizar.
27. A espera é sempre uma faixa, nunca um número só, arredondada para fora de 5 em 5 min, e nunca com o teto no passado. Com menos de 30 permanências medidas no tamanho do grupo, a página diz que é uma estimativa inicial.
28. `php artisan seatline:wait-benchmark` simula noites com semente fixa e confere: com a noite no ritmo do histórico, pelo menos 75% das esperas reais caem dentro da faixa mostrada na entrada e no máximo 20% passam do teto; com a noite 15% mais lenta ou mais rápida, pelo menos 65% caem dentro. O número único "posição × giro médio" entra na saída como comparação.
29. Cada entrada guarda a faixa que foi mostrada e a espera real, e o acerto dos últimos 30 dias é calculado com o número de casos.
30. A posição de quem espera nunca aumenta. Conta quem entrou antes e ainda espera ou foi chamado, na ordem de entrada; desfazer uma chamada não muda a posição de ninguém, e dois grupos que entram no mesmo segundo ficam em posições diferentes. Um grupo menor pode ser chamado antes de um maior, e a página explica isso.
31. Chamar reserva a mesa para o grupo pela tolerância. A página do cliente muda para "sua mesa está pronta" com a contagem, e o aviso por e-mail sai se houver e-mail.
32. Toda chamada que não termina com o grupo sentado devolve a mesa no mesmo instante: tolerância vencida (a entrada vira não comparecimento e o painel sugere o próximo), cliente que sai pelo link, grupo tirado pela recepção e chamada desfeita. A mesa não é solta antes do fim da tolerância da chamada, mesmo que a tolerância de reserva seja menor. O sistema não chama ninguém sozinho.
33. O cliente sai da fila pelo link, e a posição dos outros diminui.
34. Na porta, todos usam o mesmo endereço de rede: 40 grupos que entram na fila pelo mesmo endereço em uma hora conseguem entrar e acompanhar a página sem bloqueio. A recepção sempre consegue incluir um grupo.

### Turno

35. O painel tem três vistas. **Salão**: a planta, a fila na porta e o relógio da noite com as reservas presas nele (escolher uma mesa mostra só as dela). **Reservas**: a tabela do dia, com quem chega, quem atrasou, quem está sentado, cancelamentos e faltas. **Relatório** (critério 41). Ações: sentar, liberar mesa, mover de mesa, mudar número de pessoas, cancelar, marcar não comparecimento, sentar grupo sem reserva e criar reserva. Mover e mudar o número de pessoas valem para qualquer dia, pela lista de Reservas. A reserva criada pela recepção (telefone) não tem o máximo do link nem a antecedência mínima, aceita a escolha da mesa e passa pela mesma chave única.
36. Reserva sem chegada: depois do horário aparece como atrasada; vencida a tolerância, vira não comparecimento e libera a mesa (automático ou manual, configurável). Com outro grupo ainda na mesa dela, a falta automática espera: a tolerância conta da saída desse grupo. A recepção marca à mão quando quiser. A próxima reserva do mesmo contato mostra, em Reservas, quantas faltas ele tem.
37. Grupo que fica além do previsto continua segurando a mesa enquanto ela estiver livre. Quando isso colide com a reserva seguinte, o painel avisa antes do horário e oferece mover a reserva para outra mesa livre.
38. Bloqueio por data ou por turno: o período some da reserva pública. Ao criar o bloqueio, as reservas que já existem no período são listadas para a recepção resolver.
39. Avisos: lista com destinatário, texto e estado (enviado, falhou, só link). Falha de envio não derruba a reserva; o aviso é tentado até 5 vezes, com intervalo crescente (1, 5, 15 e 60 min), e pode ser reenviado à mão. Dois processos nunca entregam o mesmo aviso duas vezes.
40. Se o relógio do sistema (`seatline:tick`) parar por mais de 3 min, o painel mostra o aviso com o horário da última passada.
41. A vista Relatório mostra, da noite e dos últimos 30 dias: o acerto da estimativa de espera com o número de casos, as faltas de reserva e de chamada, e os avisos com o estado de cada um.

### Acesso e dados

42. `/painel` exige entrada. Recepção opera o turno; só gerente altera planta, turnos, bloqueios e ajustes (a recepção recebe 403). Entrada errada repetida é limitada.
43. Links de cliente usam segredo aleatório de pelo menos 128 bits. O banco guarda o hash, para a busca, e o segredo cifrado com a chave da aplicação, para remontar o link; em nenhuma tabela ele aparece em claro. Segredo errado responde 404 igual ao de página inexistente, e só segredo errado conta para o limite de tentativas. Essas páginas levam `noindex` e não vazam o link por `Referer`.
44. Nome, e-mail e telefone de cliente não aparecem nos logs. `seatline:prune` anonimiza reservas, entradas de fila e avisos mais antigos que o prazo configurado (90 dias por padrão) e mantém as durações, que alimentam a estimativa. Depois dele, o teste procura os nomes, e-mails e telefones gerados em todas as tabelas e não acha nenhum.
45. Nenhuma tela usa script inline nem estilo inline; o teste de navegador falha com qualquer violação de CSP ou erro no console.

### Telas

46. Toda tela do produto e toda página de `site/` têm teste no Playwright, em Chromium, Firefox e WebKit, a 320, 375, 768, 1024, 1440 e 1920 px, nos dois temas, com e sem `prefers-reduced-motion`. Reprova: rolagem lateral, texto cortado ou sobreposto, alvo de toque menor que 24 px, menu ou diálogo inalcançável no celular, imagem quebrada, erro no console, contraste abaixo de AA (medido com o axe). O teste fica no repositório e roda no CI.
47. Cada tela tem os estados vazio, carregando, erro, sucesso, texto longo e muitos dados. Uso completo por teclado (inclusive planta, relógio da noite e editor), foco visível e `prefers-reduced-motion` respeitado. Os dois temas existem em todas as telas, com o escuro por padrão. Prints em `docs/evidencias/design/`.
48. As telas seguem a ficha de desenho (`docs/arquitetura.md`, seção "Desenho"): os seis papéis de cor nos dois temas, as medidas, os componentes, o movimento e a composição (a planta é a tela, a fila fica na porta à esquerda, o relógio da noite embaixo, três vistas no alto; no celular a planta é arrastável, a fila é uma gaveta e o relógio fica preso embaixo). Quem revisa põe a tela ao lado da ficha.

### Repositório e página

49. `site/` abre sem build e segue a mesma ficha: a primeira dobra é a planta do salão à noite, com dados gravados do produto rodando, e arrastar o relógio acende e apaga as mesas. Traz prints e vídeo reais. Sem JavaScript, todo o conteúdo continua legível.
50. O repositório tem licença MIT, guia de contribuição, código de conduta, política de segurança, modelos de issue e PR, CI (SQLite, PostgreSQL e MySQL; os três navegadores), lista de primeiras tarefas, `README.md` e `README.en.md`. Nenhum arquivo, print, vídeo ou commit traz caminho do Mac, usuário ou nome do dono. Todo o código está em inglês e as ferramentas do projeto são comandos Artisan, salvo o teste de página, que é TypeScript no Playwright.

## Fora da v1

- WhatsApp e SMS. Dependem de conta e credenciais do dono; a v1 avisa por e-mail e por link com QR.
- Sinal ou pagamento de reserva, taxa de não comparecimento.
- Mais de uma casa por instalação.
- Lembrete automático antes da reserva e lista de espera para horário lotado.
- Cadastro de cliente, histórico de preferências, fidelidade.
- Integração com Google, iFood ou outro agregador; exportar para agenda.
- Planta com paredes livres: a v1 tem mesas e elementos retangulares com rótulo.
- Atualização por websocket; a v1 atualiza por consulta a cada poucos segundos.
- Relatórios além do acerto da estimativa, das faltas e dos avisos.
- Outros idiomas na interface (só português do Brasil).
- CAPTCHA. O abuso é contido por limites por contato, por sessão e por endereço; é limite conhecido.
- Recuperação de senha por e-mail. Quem esquece a senha pede ao gerente, que roda `seatline:user`.
- Aplicativo nativo.

## Depende do dono ou de terceiros

- Credenciais de WhatsApp, SMS e de um servidor de e-mail real.
- Conferir num celular físico. Neste Mac a conferência é por navegador, um caso por vez.
