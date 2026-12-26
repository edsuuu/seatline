import type { Page } from '@playwright/test';
import { Matrix } from '../support/matrix';
import { Scenarios } from '../support/scenarios';
import { Staff } from '../support/staff';
import { expect, test } from '../support/test';

const base = Scenarios.url('film');

// O campo de data segue o idioma do navegador, não o da página.
test.use({ launchOptions: { args: ['--lang=pt-BR'], env: { ...process.env, LANGUAGE: 'pt_BR' } as Record<string, string> } });

// O mesmo momento nos dois temas: a página é aberta de novo e, quando precisa, preparada de novo.
const shoot = async (page: Page, name: string, prepare: () => Promise<unknown> = async () => {}): Promise<void> => {
    for (const theme of Matrix.themes) {
        await page.context().addCookies([{ name: 'theme', value: theme, url: base }]);
        await page.reload();
        await prepare();
        await page.evaluate(() => document.fonts.ready);
        await page.screenshot({ path: `test-results/site/${name}-${theme}.png` });
    }
};

test('prints da página do projeto e do README', async ({ page, browser }) => {
    test.setTimeout(120_000);
    await page.setViewportSize({ width: 1440, height: 900 });
    await Staff.enter(page, base);
    await shoot(page, 'floor');
    await page.goto(`${base}/painel/relatorio`);
    await shoot(page, 'report');

    const phone = { viewport: { width: 375, height: 812 }, deviceScaleFactor: 2, locale: 'pt-BR', timezoneId: 'America/Sao_Paulo' };
    const manager = await (await browser.newContext({ ...phone, storageState: await page.context().storageState() })).newPage();
    await manager.goto(`${base}/painel/relatorio`);
    await shoot(manager, 'report-phone');
    await manager.context().close();

    const client = await (await browser.newContext(phone)).newPage();

    const choose = async (): Promise<void> => {
        await client.getByRole('radio', { name: '4 pessoas', exact: true }).check();
        await client.getByRole('radio', { name: '21:30', exact: true }).check();
        await client.getByRole('heading', { name: '21:30' }).waitFor();
        await client.evaluate(() => scrollTo(0, 0));
    };
    await client.goto(`${base}/reservar`);
    await shoot(client, 'booking', choose);
    await client.getByLabel('Nome', { exact: true }).fill('Lia Ferro');
    await client.getByLabel('E-mail').fill('lia@example.test');
    await client.getByRole('button', { name: 'Confirmar reserva' }).click();
    await client.waitForURL('**/reserva/*');
    await shoot(client, 'booked');

    await client.goto(`${base}/fila`);
    await client.getByRole('radio', { name: '2 pessoas', exact: true }).check();
    await client.getByLabel('Seu nome').fill('Ana Prado');
    await client.getByRole('button', { name: 'Entrar na fila' }).click();
    await client.waitForURL('**/fila/*');
    await shoot(client, 'queue-waiting');

    await page.goto(`${base}/painel`);
    await page.locator('[data-label="7"]').focus();
    await page.keyboard.press('Enter');
    await page.getByText('Escolher outro grupo').click();
    await page.getByRole('button', { name: 'Chamar Ana Prado' }).click();
    await expect(client.getByRole('heading', { name: 'Sua mesa está pronta' })).toBeVisible({ timeout: 15_000 });
    await shoot(client, 'queue-called');

    await page.getByRole('button', { name: 'Sentar Ana Prado' }).click();
    await expect(client.getByRole('heading', { name: 'Seu grupo já está na mesa' })).toBeVisible({ timeout: 15_000 });
    await shoot(client, 'queue-seated');
    await client.context().close();
});
