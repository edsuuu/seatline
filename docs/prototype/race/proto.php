<?php
declare(strict_types=1);
// Protótipo descartável: a mesma mesa nunca fica com duas reservas no mesmo quarto de hora.
// Garantia: UNIQUE (table_id, slot), slot = instante UTC / 900. Processos concorrentes.
$dsn = getenv('DSN'); $modo = $argv[1];
$pdo = new PDO($dsn, getenv('DBUSER') ?: null, getenv('DBPASS') ?: null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$sqlite = str_starts_with($dsn, 'sqlite');
if ($sqlite) { $pdo->exec('PRAGMA busy_timeout=20000'); $pdo->exec('PRAGMA journal_mode=WAL'); }
$begin = fn () => $pdo->exec($sqlite ? 'BEGIN IMMEDIATE' : 'BEGIN');

function slot(string $local, string $tz): int { return intdiv((new DateTimeImmutable($local, new DateTimeZone($tz)))->getTimestamp(), 900); }

// Tenta as candidatas em ordem; cada candidata é um conjunto de mesas (junção). Tudo ou nada por candidata.
function reserve(PDO $pdo, callable $begin, int $worker, string $caso, array $candidatas, int $inicio, int $quartos): ?string
{
    foreach ($candidatas as $mesas) {
        sort($mesas);
        $begin();
        try {
            $pdo->prepare('INSERT INTO reservations (worker, caso, mesas, inicio, quartos) VALUES (?, ?, ?, ?, ?)')->execute([$worker, $caso, implode('+', $mesas), $inicio, $quartos]);
            $id = (int) $pdo->lastInsertId();
            $ins = $pdo->prepare('INSERT INTO table_slots (table_id, slot, reservation_id) VALUES (?, ?, ?)');
            foreach ($mesas as $mesa) for ($s = $inicio; $s < $inicio + $quartos; $s++) $ins->execute([$mesa, $s, $id]);
            $pdo->exec('COMMIT');
            return implode('+', $mesas);
        } catch (PDOException $exception) {
            $pdo->exec('ROLLBACK');
            // 23000 (SQLite, MySQL) e 23505 (PostgreSQL): mesa ocupada, tenta a próxima. 40001/40P01: impasse, tenta a mesma de novo.
            if (! in_array($exception->getCode(), ['23000', '23505', '40001', '40P01'], true)) throw $exception;
        }
    }
    return null;
}

if ($modo === 'setup') {
    foreach (['table_slots', 'reservations', 'naive'] as $t) $pdo->exec("DROP TABLE IF EXISTS $t");
    $auto = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'SERIAL PRIMARY KEY';
    $pdo->exec("CREATE TABLE reservations (id $auto, worker INT, caso VARCHAR(20), mesas VARCHAR(40), inicio BIGINT, quartos INT)");
    $pdo->exec('CREATE TABLE table_slots (table_id INT NOT NULL, slot BIGINT NOT NULL, reservation_id INT NOT NULL, PRIMARY KEY (table_id, slot))');
    $pdo->exec('CREATE TABLE naive (worker INT, table_id INT, inicio BIGINT, fim BIGINT)');
    exit(0);
}
if ($modo === 'worker') {
    $n = (int) $argv[2]; $largada = (float) $argv[3];
    $tz = 'America/Sao_Paulo';
    usleep((int) max(0, ($largada - microtime(true)) * 1e6));
    $out = [];
    // 1. Mesma mesa, mesmo horário.
    $out[] = 'igual=' . (reserve($pdo, $begin, $n, 'igual', [[1]], slot('2027-03-12 20:00', $tz), 8) ?? '-');
    // 2. Mesma mesa, horários deslocados que se sobrepõem, atravessando a meia-noite (22:00 a 02:45 de início, 2 h cada).
    $out[] = 'virada=' . (reserve($pdo, $begin, $n, 'virada', [[2]], slot('2027-03-12 22:00', $tz) + ($n % 20), 8) ?? '-');
    // 3. Junção: uns querem a 3 sozinha, outros 3+4, outros 4+5.
    $pedido = [[[3]], [[3, 4]], [[5, 4]]][$n % 3];
    $out[] = 'juncao=' . (reserve($pdo, $begin, $n, 'juncao', $pedido, slot('2027-03-12 20:00', $tz), 8) ?? '-');
    // 4. Seis mesas iguais, todos querem qualquer uma: tenta a próxima candidata.
    $candidatas = [[10], [11], [12], [13], [14], [15]];
    $out[] = 'qualquer=' . (reserve($pdo, $begin, $n, 'qualquer', $candidatas, slot('2027-03-12 20:00', $tz), 8) ?? '-');
    // 5. Noite em que o relógio volta (Nova York, 01/11/2026): 01:15 acontece duas vezes.
    $ny = new DateTimeZone('America/New_York');
    $primeira = intdiv((new DateTimeImmutable('2026-11-01 01:45 EDT'))->getTimestamp(), 900);
    $segunda = intdiv((new DateTimeImmutable('2026-11-01 01:15 EST'))->getTimestamp(), 900);
    $out[] = 'volta=' . (reserve($pdo, $begin, $n, 'volta', [[20]], $n % 2 === 0 ? $primeira : $segunda, $n % 2 === 0 ? 4 : 2) ?? '-');
    // Ingênuo: consulta a sobreposição, decide no PHP e grava. Sem UNIQUE.
    $inicio = slot('2027-03-12 20:00', $tz);
    $livre = (int) $pdo->query("SELECT COUNT(*) FROM naive WHERE table_id = 1 AND inicio < " . ($inicio + 8) . " AND fim > $inicio")->fetchColumn() === 0;
    usleep(2000);
    if ($livre) { $pdo->exec("INSERT INTO naive VALUES ($n, 1, $inicio, " . ($inicio + 8) . ')'); $out[] = 'ingenuo=1'; }
    echo implode(' ', $out), " fim\n";
    exit(0);
}
if ($modo === 'check') {
    $conta = fn (string $sql) => (int) $pdo->query($sql)->fetchColumn();
    $r = [
        'igual: reservas (esperado 1)' => $conta("SELECT COUNT(*) FROM reservations WHERE caso = 'igual'"),
        'qualquer: reservas (esperado 6)' => $conta("SELECT COUNT(*) FROM reservations WHERE caso = 'qualquer'"),
        'qualquer: mesas distintas (esperado 6)' => $conta("SELECT COUNT(DISTINCT mesas) FROM reservations WHERE caso = 'qualquer'"),
        'volta: reservas (esperado 1; as duas se sobrepõem em UTC)' => $conta("SELECT COUNT(*) FROM reservations WHERE caso = 'volta'"),
        'reserva com quartos faltando ou sobrando (esperado 0)' => $conta("SELECT COUNT(*) FROM reservations r WHERE (SELECT COUNT(*) FROM table_slots s WHERE s.reservation_id = r.id) <> r.quartos * (LENGTH(r.mesas) - LENGTH(REPLACE(r.mesas, '+', '')) + 1)"),
        'quartos sem reserva (esperado 0)' => $conta('SELECT COUNT(*) FROM table_slots s WHERE NOT EXISTS (SELECT 1 FROM reservations r WHERE r.id = s.reservation_id)'),
        'ingenuo: reservas na mesma mesa e horário (seria 1)' => $conta('SELECT COUNT(*) FROM naive'),
    ];
    foreach ($r as $k => $v) echo "$k: $v\n";
    echo 'virada: ', implode(' ', $pdo->query("SELECT inicio - (SELECT MIN(inicio) FROM reservations WHERE caso = 'virada') FROM reservations WHERE caso = 'virada' ORDER BY inicio")->fetchAll(PDO::FETCH_COLUMN)), " (inícios em quartos; diferença mínima 8)\n";
    echo 'juncao: ', implode(' | ', $pdo->query("SELECT mesas FROM reservations WHERE caso = 'juncao' ORDER BY mesas")->fetchAll(PDO::FETCH_COLUMN)), " (nenhuma mesa repetida)\n";
    // Contraprova do horário de verão, sem concorrência: comparar hora local como texto deixa passar a sobreposição.
    $a = ['2026-11-01 01:45', '2026-11-01 02:45']; // 01:45 EDT + 60 min reais termina 01:45 EST; somando no relógio local vira 02:45
    $b = ['2026-11-01 01:15', '2026-11-01 01:45']; // 01:15 EST + 30 min
    echo 'hora local como texto diz que A e B se sobrepõem: ', ($a[0] < $b[1] && $a[1] > $b[0]) ? 'sim' : 'não', "; em UTC: ", ($primeira_fim = intdiv((new DateTimeImmutable('2026-11-01 01:45 EDT'))->getTimestamp(), 900) + 4) > intdiv((new DateTimeImmutable('2026-11-01 01:15 EST'))->getTimestamp(), 900) ? 'sim' : 'não', "\n";
}
