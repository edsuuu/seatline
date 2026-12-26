import { Scenarios } from '../support/scenarios';
import { Staff } from '../support/staff';
import { expect, test } from '../support/test';

const base = Scenarios.url('film');
const size = { width: 1280, height: 720 };

test('vídeo da mesa virando', async ({ page, browser }) => {
    test.setTimeout(120_000);
    // Entra numa página à parte: a senha digitada não aparece no vídeo.
    await Staff.enter(page, base);
    const storageState = await page.context().storageState();
    const context = await browser.newContext({ storageState, viewport: size, locale: 'pt-BR', timezoneId: 'America/Sao_Paulo', recordVideo: { dir: 'test-results/video', size } });
    const film = await context.newPage();
    // Tempo para quem assiste ler o que mudou.
    const beat = (seconds: number): Promise<void> => film.waitForTimeout(seconds * 1000);

    await film.goto(`${base}/painel`);
    await film.evaluate(() => document.fonts.ready);
    await film.screenshot({ path: 'test-results/site/turn-poster.png' });
    await beat(1.5);

    const clock = film.getByLabel('Hora mostrada na planta');
    for (let step = 0; step < 15; step++) {
        await clock.press('ArrowRight');
        await beat(0.22);
    }
    await beat(1.5);
    await film.getByRole('button', { name: 'Voltar para agora' }).click();
    await beat(1.5);

    for (const label of ['3', '11']) {
        const table = film.locator(`[data-label="${label}"]`);
        await expect(table).toHaveAttribute('data-state', 'seated');
        await table.click();
        await film.getByRole('heading', { name: `Mesa ${label}` }).waitFor();
        await beat(1.8);
        await film.getByRole('button', { name: 'Liberar mesa' }).click();
        await expect(table).toHaveAttribute('data-state', 'free');
        await beat(2);
        await film.getByRole('button', { name: /^Chamar / }).first().click();
        await expect(table).toHaveAttribute('data-state', 'called');
        await beat(2.2);
        await film.getByRole('button', { name: /^Sentar / }).first().click();
        await expect(table).toHaveAttribute('data-state', 'seated');
        await beat(1.8);
        await film.getByRole('button', { name: 'Voltar para a porta' }).click();
        await beat(1.8);
    }

    await film.close();
    await film.video()!.saveAs('test-results/site/turn.webm');
    await context.close();
});
