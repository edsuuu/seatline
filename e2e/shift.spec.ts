import { Matrix } from './support/matrix';
import { Scenarios } from './support/scenarios';
import { Staff } from './support/staff';
import { expect, test } from './support/test';

const base = Scenarios.url('turn');

for (const [index, width] of Matrix.flowWidths.entries()) {
    test.describe(`${width} px`, () => {
        test.use({ viewport: { width, height: Matrix.heights[width] } });

        test('a recusa de sentar em mesa ocupada diz o que fazer', async ({ page }) => {
            await Staff.enter(page, base, '/painel', 'recepcao');
            // Sem o aviso de conflito a mesa 2 também passou do previsto: a reserva seguinte dela é a das 23:00.
            await page.locator('[data-label="2"]').click();
            await page.getByRole('button', { name: /^23:00/ }).click();
            await page.getByRole('button', { name: 'Sentar', exact: true }).click();

            await expect(page.getByRole('alert').filter({ hasText: 'Mesa 2 ainda ocupada: libere ou mova.' })).toBeVisible();
        });

        test('sentar sem reserva numa mesa livre e liberar', async ({ page }) => {
            const label = ['28', '42'][index];
            await Staff.enter(page, base, '/painel', 'recepcao');
            await page.locator(`[data-label="${label}"]`).click();
            await page.getByLabel('Nome, se quiser').fill('Sem reserva');
            await page.getByRole('button', { name: 'Sentar sem reserva' }).click();
            await expect(page.locator(`[data-label="${label}"]`)).toHaveAttribute('data-state', 'seated');
            await page.getByRole('button', { name: 'Liberar mesa' }).click();
            await expect(page.locator(`[data-label="${label}"]`)).toHaveAttribute('data-state', 'free');
        });

        test('criar reserva acima do máximo do link', async ({ page }) => {
            await Staff.enter(page, Scenarios.url('demo'), '/painel/reservas/nova');
            const sized = page.waitForResponse('**/livewire-*/update');
            await page.getByLabel('Pessoas').fill('11');
            await sized;
            await page.getByLabel('Dia').fill(['2026-11-16', '2026-11-17'][index]);
            await expect(page.getByText(['segunda-feira, 16', 'terça-feira, 17'][index])).toBeVisible();
            await page.locator('input[name=startSlot]').first().check();
            const table = page.getByLabel('Mesa', { exact: true });
            await expect(table.locator('option')).toHaveCount(2);
            await table.selectOption({ index: 1 });
            await page.getByLabel('Nome', { exact: true }).fill(`Festa ${width}`);
            await page.getByRole('button', { name: 'Criar reserva' }).click();

            await expect(page.getByRole('heading', { name: `Reserva de Festa ${width} anotada` })).toBeVisible();
            await expect(page.getByLabel('Link para mandar ao cliente')).toHaveValue(/\/reserva\//);
        });
    });
}

for (const [index, width] of Matrix.flowWidths.entries()) {
    test(`a reserva de outro dia muda de mesa e de tamanho só com o teclado, em ${width} px`, async ({ page }) => {
        await page.setViewportSize({ width, height: Matrix.heights[width] });
        const date = ['2026-11-18', '2026-11-19'][index];
        await Staff.enter(page, Scenarios.url('demo'), `/painel/reservas/nova?dia=${date}`, 'recepcao');
        await page.locator('input[name=startSlot]').first().check();
        await page.getByLabel('Nome', { exact: true }).fill(`Muda ${width}`);
        await page.getByRole('button', { name: 'Criar reserva' }).click();
        await expect(page.getByRole('heading', { name: `Reserva de Muda ${width} anotada` })).toBeVisible();

        await page.goto(`${Scenarios.url('demo')}/painel/reservas?dia=${date}`);
        const button = page.getByRole('button', { name: `Alterar a reserva de Muda ${width}` });
        await button.press('Enter');
        await expect(button).toHaveAttribute('aria-expanded', 'true');
        const panel = page.getByRole('group', { name: `Alterar a reserva de Muda ${width}` });

        const target = panel.getByLabel('Mover para');
        await target.selectOption({ index: 1 });
        await target.press('Tab');
        await page.keyboard.press('Enter');
        await expect(page.getByText('Reserva movida para a mesa')).toBeVisible();

        await panel.getByLabel('Número de pessoas').fill('1');
        await page.keyboard.press('Enter');
        await expect(page.getByText('Número de pessoas mudado.')).toBeVisible();
        await expect(page.getByRole('row', { name: `Muda ${width}` }).first()).toContainText('1 pessoa');
    });
}

test('o conflito de permanência aparece e a reserva muda de mesa', async ({ page }) => {
    await Staff.enter(page, base, '/painel', 'recepcao');
    const conflict = page.locator('[data-conflict]');
    await expect(conflict).toContainText('passou do previsto');
    await expect(conflict).toContainText('chega às 20:30');

    await conflict.getByRole('button').first().click();

    await expect(page.getByText('Reserva movida para a mesa')).toBeVisible();
    await expect(conflict).toHaveCount(0);
});

test('duas telas do salão: o que uma muda, a outra mostra sozinha', async ({ page, context }) => {
    await Staff.enter(page, base);
    const other = await context.newPage();
    await other.goto(`${base}/painel?mesa=7`);
    await other.getByRole('button', { name: 'Liberar mesa' }).click();
    await expect(other.getByText('Mesa liberada.')).toBeVisible();

    await expect(page.locator('[data-label="7"]')).not.toHaveAttribute('data-state', 'seated', { timeout: 15_000 });
});
