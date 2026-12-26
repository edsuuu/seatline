import { Matrix } from './support/matrix';
import { Scenarios } from './support/scenarios';
import { Staff } from './support/staff';
import { expect, test } from './support/test';

const base = Scenarios.url('journey');

test('uma noite inteira: link, salão, telefone, fila, chamada, falta e cancelamento', async ({ page, browser }) => {
    test.setTimeout(120_000);
    await page.setViewportSize({ width: 1440, height: Matrix.heights[1440] });
    page.on('dialog', (dialog) => dialog.accept());
    const client = await (await browser.newContext({ viewport: { width: 375, height: 812 }, locale: 'pt-BR' })).newPage();
    client.on('dialog', (dialog) => dialog.accept());

    const book = async (name: string, contact: string): Promise<string> => {
        await client.goto(`${base}/reservar`);
        await client.getByRole('button', { name: 'Confirmar reserva' }).waitFor();
        await client.locator('input[name=startSlot]').last().check();
        await client.getByLabel('Nome', { exact: true }).fill(name);
        await client.getByLabel('E-mail').fill(contact);
        await client.getByRole('button', { name: 'Confirmar reserva' }).click();
        await client.waitForURL('**/reserva/*');

        return client.url();
    };

    await test.step('reserva pelo link aparece no painel', async () => {
        await book('Reserva pelo link', 'link@example.test');
        await expect(client.getByText('Confirmada')).toBeVisible();
        await Staff.enter(page, base, '/painel/reservas', 'gerente');
        await expect(page.getByText('Reserva pelo link').first()).toBeVisible();
    });

    await test.step('quem não veio libera a mesa', async () => {
        await page.goto(`${base}/painel`);
        const table = page.locator('[data-label="7"]');
        await expect(table).toHaveAttribute('data-state', 'late');
        await table.focus();
        await page.keyboard.press('Enter');
        await page.getByRole('button', { name: 'Não veio', exact: true }).click();
        await expect(table).not.toHaveAttribute('data-state', 'late');
    });

    await test.step('reserva por telefone acima do máximo do link', async () => {
        await page.goto(`${base}/painel/reservas/nova`);
        const sized = page.waitForResponse('**/livewire-*/update');
        await page.getByLabel('Pessoas').fill('11');
        await sized;
        await page.getByLabel('Dia').fill('2026-11-16');
        await expect(page.getByText('segunda-feira, 16')).toBeVisible();
        await page.locator('input[name=startSlot]').first().check();
        const table = page.getByLabel('Mesa', { exact: true });
        await expect(table.locator('option')).toHaveCount(2);
        await table.selectOption({ index: 1 });
        await page.getByLabel('Nome', { exact: true }).fill('Mesa grande por telefone');
        await page.getByRole('button', { name: 'Criar reserva' }).click();
        await expect(page.getByRole('heading', { name: 'Reserva de Mesa grande por telefone anotada' })).toBeVisible();
    });

    await test.step('fila pela porta, chamada na mesa que vagou e grupo na mesa', async () => {
        await client.goto(`${base}/fila`);
        await client.getByRole('radio', { name: '4 pessoas' }).check();
        await client.getByLabel('Seu nome').fill('Família da porta');
        await client.getByRole('button', { name: 'Entrar na fila' }).click();
        await client.waitForURL('**/fila/*');

        await page.goto(`${base}/painel`);
        const table = page.locator('[data-label="7"]');
        await table.focus();
        await page.keyboard.press('Enter');
        // Quem chegou antes e cabe na mesa é a sugestão; a recepção escolhe este na lista.
        await expect(page.getByText('O próximo que cabe é')).not.toContainText('Família da porta');
        await page.getByText('Escolher outro grupo').click();
        await page.getByRole('button', { name: 'Chamar Família da porta' }).click();
        await expect(table).toHaveAttribute('data-state', 'called');
        await expect(client.getByRole('heading', { name: 'Sua mesa está pronta' })).toBeVisible({ timeout: 15_000 });

        await page.getByRole('button', { name: 'Sentar Família da porta' }).click();
        await expect(table).toHaveAttribute('data-state', 'seated');
    });

    await test.step('cancelamento pelo link', async () => {
        await book('Desiste depois', 'desiste@example.test');
        await client.getByRole('button', { name: 'Cancelar reserva' }).click();
        await expect(client.getByRole('heading', { name: 'Reserva cancelada' })).toBeVisible();
    });

    await test.step('o relatório conta a noite', async () => {
        await page.goto(`${base}/painel/relatorio`);
        await expect(page.getByRole('heading', { name: 'Esta noite', exact: true })).toBeVisible();
        await expect(page.getByText('Desiste depois').first()).toBeVisible();
    });

    await client.context().close();
});
