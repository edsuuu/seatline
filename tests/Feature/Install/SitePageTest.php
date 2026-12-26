<?php

declare(strict_types=1);

/**
 * Sem JavaScript, a página do projeto mostra a hora que veio no HTML. Ela tem de ser a mesma da gravação, ou a planta
 * pularia ao abrir. Regravou a noite, atualize o HTML.
 */
it('shows in the static page the same night that was recorded', function (): void {
    $night = json_decode((string) file_get_contents(base_path('site/media/night.json')), true, flags: JSON_THROW_ON_ERROR);
    $html = (string) file_get_contents(base_path('site/index.html'));
    $stage = explode('<footer', $html)[0];

    expect(preg_match('/<output[^>]*>([\d:]+)</', $html, $clock))->toBe(1);
    $step = array_column($night['steps'], null, 'time')[$clock[1]];

    preg_match_all('/data-table="([^"]+)" data-state="([^"]+)".*?class="sign"[^>]*>([^<]*)</s', $stage, $tables, PREG_SET_ORDER);
    $shown = [];
    foreach ($tables as [, $label, $state, $sign]) {
        $shown[$label] = [$state, $sign];
    }
    expect($shown)->toEqual($step['tables']);

    preg_match_all('#<strong>([^<]+)</strong><span class="soft">([^<]+)</span><span class="detail">([^<]+)<#', $stage, $places, PREG_SET_ORDER);
    expect(array_map(fn (array $place): array => array_slice($place, 1), $places))
        ->toBe(array_map(fn (array $group): array => [$group['name'], "{$group['party']}, há {$group['waited']} min", $group['detail']], $step['queue']));

    preg_match_all('#<dd>([^<]+)</dd>#', $html, $numbers);
    ['reservations' => $reservations, 'no_shows' => $noShows, 'calls' => $calls, 'call_no_shows' => $callNoShows, 'quoted_waits' => $waits, 'quoted_waits_inside' => $inside] = $night['report'];
    expect($numbers[1])->toBe([(string) $reservations, (string) $noShows, (string) $calls, (string) $callNoShows, "{$inside} de {$waits}"]);
});

// O atalho `font` devolve o tamanho óptico para automático, e o 4 da Bodoni passa a parecer 1.
it('never resets the optical size of the title font', function (): void {
    expect((string) file_get_contents(base_path('site/site.css')))
        ->toContain('font-optical-sizing: none;')
        ->not->toMatch('/[\s;{]font:/');
});
