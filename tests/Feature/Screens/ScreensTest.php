<?php

declare(strict_types=1);

use App\Models\User;

it('answers every staff screen with and without a house', function (): void {
    $addresses = ['/painel', '/painel/reservas', '/painel/reservas/nova', '/painel/relatorio', '/painel/planta', '/painel/reservas/bloqueios', '/painel/ajustes', '/painel/porta'];
    $this->actingAs(User::factory()->create(['role' => 'manager']));

    foreach ($addresses as $address) {
        $this->get($address)->assertOk();
    }

    $this->openVenue(3);
    $this->reserve('20:00');
    foreach ($addresses as $address) {
        $this->get($address)->assertOk()->assertSee('Casa Lamparim');
    }
});

it('shows the house report without inventing a number', function (): void {
    $this->openVenue();
    $this->reserve('20:00');

    $this->actingAs(User::factory()->create())->get('/painel/relatorio')
        ->assertSeeInOrder(['Esta noite', 'Ainda não houve espera para medir.', 'Reservas', '1', 'Últimos 30 dias', 'Avisos desta noite']);
});

it('keeps the theme in a cookie and starts dark', function (): void {
    $this->get('/reservar')->assertSee('data-theme="dark"', false);

    $this->from('/reservar')->post('/tema', ['theme' => 'light'])->assertRedirect('/reservar')->assertPlainCookie('theme', 'light');
    $this->withUnencryptedCookie('theme', 'light')->get('/reservar')->assertSee('data-theme="light"', false);
    $this->withUnencryptedCookie('theme', '"><script>')->get('/reservar')->assertSee('data-theme="dark"', false);

    $this->post('/tema', ['theme' => 'roxo'])->assertRedirect()->assertCookieMissing('theme');
});

it('has no inline style or script without a nonce on any screen', function (): void {
    $this->openVenue(3);
    $this->actingAs(User::factory()->create(['role' => 'manager']));

    foreach (['/reservar', '/fila', '/painel/porta', '/painel/ajustes', '/painel/reservas/bloqueios', '/design-system', '/painel', '/painel/planta', '/painel/reservas', '/painel/reservas/nova', '/painel/relatorio', '/nao-existe'] as $address) {
        $html = (string) $this->get($address)->getContent();
        expect($html)->not->toMatch('/\sstyle="/')->and($html)->not->toMatch('/<(script|style)(?![^>]*nonce=)[^>]*>/');
    }
});
