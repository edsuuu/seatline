#!/bin/sh
# uso: DSN=... ./corrida.sh 40
N=${1:-40}
php proto.php setup || exit 1
LARGADA=$(php -r 'echo microtime(true) + 1.5;')
PIDS=""
i=0
while [ $i -lt $N ]; do php proto.php worker $i $LARGADA > "saida.$i.txt" 2>&1 & PIDS="$PIDS $!"; i=$((i+1)); done
for p in $PIDS; do wait $p; done
grep -L " fim" saida.*.txt | head -3 | while read f; do echo "ERRO em $f:"; head -3 "$f"; done
php proto.php check
