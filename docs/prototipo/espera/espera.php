<?php
declare(strict_types=1);
// Protótipo descartável: a faixa de espera por sorteio (Monte Carlo) sobre as permanências já medidas é honesta?
// Mede, em noites simuladas, quantas esperas reais caíram dentro da faixa mostrada na entrada da fila.
mt_srand(20261223);
const CARGA = 0.19;
define('RITMO', getenv('RITMO') === '1');
const PLANEJADO = [0 => 90, 1 => 105, 2 => 120];
const MEDIANA = [0 => 70, 1 => 90, 2 => 110];
function faixaDe(int $pessoas): int { return $pessoas <= 2 ? 0 : ($pessoas <= 4 ? 1 : 2); }
function normal(): float { return sqrt(-2 * log((mt_rand() + 1) / (mt_getrandmax() + 2))) * cos(2 * M_PI * mt_rand() / mt_getrandmax()); }
function permanencia(int $faixa, float $humor = 1.0): int { return max(25, (int) round(MEDIANA[$faixa] * $humor * exp(0.3 * normal()))); }
function mesas(): array { $m = []; foreach ([[6, 0], [6, 1], [2, 2]] as [$n, $faixa]) for ($i = 0; $i < $n; $i++) $m[] = ['faixa' => $faixa, 'livreEm' => 0, 'sentouEm' => null, 'reservas' => []]; return $m; }
function poisson(float $media): int { $l = exp(-$media); $k = 0; $p = 1.0; do { $k++; $p *= mt_rand() / mt_getrandmax(); } while ($p > $l); return $k - 1; }
function quantil(array $v, float $q): float { sort($v); return $v[(int) floor($q * (count($v) - 1))]; }

// Quando a mesa aceita um grupo sem reserva a partir de $t: sem reserva começando dentro da permanência planejada.
function proximaVaga(array $mesa, int $t, callable $duracaoDaReserva): int
{
    foreach ($mesa['reservas'] as $r) {
        if ($r > $t - 1 && $r <= $t + PLANEJADO[$mesa['faixa']]) $t = max($t, $r) + $duracaoDaReserva();
    }
    return $t;
}

// Ritmo da noite: fator f tal que o número de mesas que já saíram hoje bate com o esperado pelo histórico esticado por f.
function ritmo(array $hoje, int $agora, array $ordenado): float
{
    if (count($hoje) < 6) return 1.0;
    $sairam = count(array_filter($hoje, fn (array $h) => $h[2]));
    $esperado = function (float $f) use ($hoje, $agora, $ordenado): float {
        $soma = 0.0;
        foreach ($hoje as [$faixa, $sentou]) {
            $lista = $ordenado[$faixa]; $alvo = ($agora - $sentou) / $f; $lo = 0; $hi = count($lista);
            while ($lo < $hi) { $m = intdiv($lo + $hi, 2); if ($lista[$m] <= $alvo) $lo = $m + 1; else $hi = $m; }
            $soma += $lo / count($lista);
        }
        return $soma;
    };
    $lo = 0.7; $hi = 1.4;
    for ($i = 0; $i < 12; $i++) { $f = ($lo + $hi) / 2; if ($esperado($f) > $sairam) $lo = $f; else $hi = $f; }
    $n = count($hoje);
    return 1 + (($lo + $hi) / 2 - 1) * $n / ($n + 10);
}

function estimar(array $mesas, array $fila, array $eu, int $agora, array $historico, int $sorteios = 200): array
{
    if (RITMO) { $f = ritmo($GLOBALS['hoje'], $agora, $GLOBALS['ordenado']); foreach ($historico as $b => $lista) $historico[$b] = array_map(fn (int $d) => (int) round($d * $f), $lista); }
    $esperas = [];
    $restantes = [];
    foreach ($mesas as $i => $mesa) {
        if (is_null($mesa['sentouEm'])) continue;
        $ja = $agora - $mesa['sentouEm'];
        $restantes[$i] = [];
        foreach ($historico[$mesa['faixa']] as $d) if ($d > $ja) $restantes[$i][] = $d - $ja;
    }
    for ($k = 0; $k < $sorteios; $k++) {
        $livre = [];
        foreach ($mesas as $i => $mesa) {
            $livre[$i] = $agora;
            if (is_null($mesa['sentouEm'])) continue;
            // Quem já passou de todas as permanências medidas: de 5 a 30 min, sem fingir que sai agora.
            $livre[$i] = $agora + (count($restantes[$i]) >= 5 ? $restantes[$i][mt_rand(0, count($restantes[$i]) - 1)] : mt_rand(5, 30));
        }
        foreach ([...$fila, $eu] as $grupo) {
            $melhor = null; $quando = PHP_INT_MAX;
            $sorteia = fn () => $historico[$grupo['faixa']][mt_rand(0, count($historico[$grupo['faixa']]) - 1)];
            foreach ($mesas as $i => $mesa) {
                if ($mesa['faixa'] !== $grupo['faixa']) continue;
                $t = proximaVaga($mesa, max($livre[$i], $agora), $sorteia);
                if ($t < $quando) { $quando = $t; $melhor = $i; }
            }
            $livre[$melhor] = $quando + $sorteia();
        }
        $esperas[] = $quando - $agora;
    }
    return [(int) (floor(quantil($esperas, 0.10) / 5) * 5), (int) (ceil(quantil($esperas, 0.90) / 5) * 5)];
}

function noite(array $historico, bool $medir, float $humor = 1.0): array
{
    $GLOBALS['hoje'] = [];
    $mesas = mesas(); $fila = []; $novas = [0 => [], 1 => [], 2 => []]; $medidas = [];
    foreach ([1, 7, 8, 12] as $i) $mesas[$i]['reservas'] = [120, 240];
    $pendentes = [];
    for ($t = 0; $t <= 420; $t++) {
        foreach ($mesas as $i => $mesa) {
            if (! is_null($mesa['sentouEm']) && $mesa['livreEm'] <= $t) { $mesas[$i]['sentouEm'] = null; $GLOBALS['hoje'][$mesa['hojeId']][2] = true; }
            if (in_array($t, $mesa['reservas'], true)) $pendentes[] = $i;
        }
        foreach ($pendentes as $k => $i) {
            if (! is_null($mesas[$i]['sentouEm'])) continue;
            $d = permanencia($mesas[$i]['faixa'], $humor); $novas[$mesas[$i]['faixa']][] = $d;
            $mesas[$i]['sentouEm'] = $t; $mesas[$i]['livreEm'] = $t + $d; $mesas[$i]['hojeId'] = count($GLOBALS['hoje']); $GLOBALS['hoje'][] = [$mesas[$i]['faixa'], $t, false]; unset($pendentes[$k]);
        }
        $taxa = $t < 60 ? 0.10 : ($t < 210 ? CARGA : ($t < 300 ? 0.08 : 0));
        for ($c = poisson($taxa); $c > 0; $c--) {
            $sorte = mt_rand(1, 100);
            $fila[] = ['faixa' => $sorte <= 45 ? 0 : ($sorte <= 85 ? 1 : 2), 'chegou' => $t, 'estimativa' => null];
        }
        foreach ($fila as $k => $grupo) {
            foreach ($mesas as $i => $mesa) {
                $reservaPerto = (bool) array_filter($mesa['reservas'], fn (int $r) => $r >= $t && $r <= $t + PLANEJADO[$mesa['faixa']]);
                if ($mesa['faixa'] !== $grupo['faixa'] || ! is_null($mesa['sentouEm']) || $reservaPerto || in_array($i, $pendentes, true)) continue;
                $d = permanencia($grupo['faixa'], $humor); $novas[$grupo['faixa']][] = $d;
                $mesas[$i]['sentouEm'] = $t; $mesas[$i]['livreEm'] = $t + $d; $mesas[$i]['hojeId'] = count($GLOBALS['hoje']); $GLOBALS['hoje'][] = [$grupo['faixa'], $t, false];
                if (! is_null($grupo['estimativa'])) $medidas[] = [...$grupo['estimativa'], $t - $grupo['chegou'], $grupo['posicao']];
                unset($fila[$k]);
                continue 2;
            }
            if ($medir && $grupo['chegou'] === $t) {
                $antes = array_slice(array_values($fila), 0, array_search($k, array_keys($fila), true));
                $fila[$k]['estimativa'] = estimar($mesas, $antes, $grupo, $t, $historico);
                $fila[$k]['posicao'] = count($antes) + 1;
            }
        }
    }
    return [$novas, $medidas];
}

$historico = [0 => [], 1 => [], 2 => []];
for ($n = 0; $n < 30; $n++) { [$novas] = noite($historico, false); foreach ($novas as $f => $d) $historico[$f] = [...$historico[$f], ...$d]; }
$ordenado = $historico; foreach ($ordenado as $b => $l) { sort($l); $ordenado[$b] = $l; }
echo 'histórico: ', implode(' / ', array_map('count', $historico)), " permanências medidas em 30 noites\n";

foreach ([['mesmo ritmo das noites medidas', 1.0], ['noite 15% mais lenta que o histórico', 1.15], ['noite 15% mais rápida', 0.85]] as [$nome, $humor]) {
    $todas = [];
    for ($n = 0; $n < 40; $n++) { [, $medidas] = noite($historico, true, $humor); $todas = [...$todas, ...$medidas]; }
    $dentro = count(array_filter($todas, fn (array $m) => $m[2] >= $m[0] && $m[2] <= $m[1]));
    $acima = count(array_filter($todas, fn (array $m) => $m[2] > $m[1]));
    $larguras = array_map(fn (array $m) => $m[1] - $m[0], $todas);
    $reais = array_map(fn (array $m) => $m[2], $todas);
    // Comparação: número único "posição × giro médio", o jeito comum.
    $unico = count(array_filter($todas, fn (array $m) => abs($m[2] - $m[3] * 80 / 14) <= 5));
    printf("%s: %d esperas; dentro da faixa %.0f%%; esperou mais que o teto %.0f%%; largura mediana %d min (p90 %d); espera real mediana %d min (p90 %d); número único acerta em ±5 min: %.0f%%\n",
        $nome, count($todas), 100 * $dentro / count($todas), 100 * $acima / count($todas), quantil($larguras, 0.5), quantil($larguras, 0.9), quantil($reais, 0.5), quantil($reais, 0.9), 100 * $unico / count($todas));
}
