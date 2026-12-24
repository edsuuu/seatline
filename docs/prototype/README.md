# Protótipos do planejamento

Descartáveis. Rodados em 23/12/2026 numa pasta temporária, que já foi apagada. Não são código do produto: os nomes de dentro dos arquivos estão em português e nada daqui é copiado para o produto. A T4 apaga `race/` e `wait/` quando terminar e deixa só este arquivo, com as medidas.

## race/: a mesma mesa nunca fica com duas reservas

40 processos PHP largam no mesmo instante (`race.sh 40`) contra o mesmo banco. A garantia é uma chave só: `PRIMARY KEY (table_id, slot)`, com `slot` igual ao instante UTC dividido por 900. Cada reserva insere uma linha por mesa e por quarto de hora, numa transação; violação da chave desfaz tudo e o processo tenta a próxima mesa candidata.

Casos, por processo: a mesma mesa no mesmo horário; a mesma mesa em horários deslocados que atravessam a meia-noite; junções que dividem uma mesa (3 sozinha, 3+4, 4+5); seis mesas iguais e todos querendo qualquer uma; e a noite em que o relógio volta em Nova York (01/11/2026), com uma reserva às 01:45 da primeira passagem (60 min) e outra às 01:15 da segunda (30 min).

| Banco | Rodadas | Mesma mesa | Qualquer de 6 | Junção | Meia-noite | Relógio voltando | Quartos soltos ou faltando |
|---|---|---|---|---|---|---|---|
| SQLite 3.54 (WAL, `BEGIN IMMEDIATE`, `busy_timeout`) | 3 | 1 reserva | 6 reservas, 6 mesas | nenhuma mesa repetida | inícios a 8 quartos ou mais | 1 reserva | 0 |
| PostgreSQL 18.7 (`embedded-postgres` 18.7.0-beta.19, porta 4371) | 3 | 1 reserva | 6 reservas, 6 mesas | nenhuma mesa repetida | inícios a 8 quartos ou mais | 1 reserva | 0 |

Contraprovas, no mesmo teste:

- A versão ingênua (consulta a sobreposição, decide no PHP e grava, sem a chave) deixou 5, 7 e 3 reservas na mesma mesa e horário no SQLite. No PostgreSQL deixou 1, 1 e 2: a janela é curta e nem toda rodada pega. No produto a contraprova força a intercalação com uma barreira.
- Comparar hora local como texto diz que as duas reservas da noite do relógio voltando não se sobrepõem (01:45 a 02:45 contra 01:15 a 01:45). Em UTC elas se sobrepõem por 30 min.

Não provado aqui: MySQL (não há neste Mac; fica para o CI). Impasse entre transações com várias linhas não apareceu em nenhuma rodada; o tratamento (repetir a mesma candidata) não foi exercitado.

Como repetir: `DSN="sqlite:$PWD/proto.sqlite" ./race.sh 40`. Para o PostgreSQL, `npm install --save-exact embedded-postgres@18.7.0-beta.19`, `node pg.mjs` e `DSN='pgsql:host=127.0.0.1;port=4371;dbname=seatline' DBUSER=seatline DBPASS=seatline ./race.sh 40`.

## wait/: a faixa de espera é honesta?

`wait.php` simula noites de um salão de 14 mesas (6 de dois, 6 de quatro, 2 de seis), com chegadas ao acaso, permanências de mediana 70, 90 e 110 min e quatro mesas com reservas. Trinta noites formam o histórico. Depois, em 40 noites por cenário, cada grupo que precisa esperar recebe uma faixa na entrada e a simulação mede a espera real.

A faixa sai de 200 sorteios: cada mesa ocupada recebe uma permanência sorteada entre as medidas que são maiores que o tempo já sentado; a fila é atendida em ordem; a faixa vai do percentil 10 ao 90, arredondada para fora de 5 em 5 min. `RITMO=1` liga o ritmo da noite, um fator que estica o histórico até o número de mesas que já saíram hoje bater com o esperado.

| Cenário | Dentro da faixa, sem ritmo | Dentro da faixa, com ritmo | Passou do teto, com ritmo | Número único (posição × giro médio) em ±5 min |
|---|---|---|---|---|
| Noite no ritmo do histórico | 83% | 79% | 13% | 7% a 8% |
| Noite 15% mais lenta | 64% | 73% | 23% | 7% a 9% |
| Noite 15% mais rápida | 78% | 83% | 5% | 11% a 12% |

De 830 a 1.090 esperas por célula. Largura mediana da faixa: 40 a 45 min, para esperas reais de mediana 49 a 75 min.

Conclusões: o sorteio entrega perto dos 80% prometidos quando a noite parece com o histórico; o ritmo da noite recupera 9 pontos na noite lenta e custa 4 na noite igual, e entra na v1; o número único quase nunca acerta. Os limites do critério 28 (75% e 65%) saem daqui.

Limites do protótipo: a carga simulada é pesada (esperas longas), só há mesas únicas e três tamanhos de grupo, ninguém desiste da fila, e as noites "reais" saem da mesma distribuição do histórico. O produto mede o acerto com dados de verdade (critério 29).

Como repetir: `php wait.php` e `RITMO=1 php wait.php` (de 1 a 2 min cada).
