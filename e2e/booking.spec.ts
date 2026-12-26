import { Matrix } from './support/matrix';
import { Scenarios } from './support/scenarios';
import { Staff } from './support/staff';
import { expect, test } from './support/test';

for (const width of Matrix.flowWidths) {
    test.describe(`${width} px`, () => {
        test.use({ viewport: { width, height: Matrix.heights[width] } });

        test('reservar pelo link, sentar pelo salão e liberar', async ({ page }) => {
            const guest = `Grupo ${width}`;

            await page.goto('/reservar');
            await page.getByRole('radio', { name: '3 pessoas' }).check();
            await expect(page.getByText('3 pessoas, sexta-feira')).toBeVisible();
            const time = page.locator('input[name=startSlot]').first();
            await time.check();
            await expect(page.getByRole('heading', { name: /^\d\d:\d\d$/ })).toBeVisible();
            await page.getByLabel('Nome', { exact: true }).fill(guest);
            await page.getByLabel('E-mail').fill('grupo@example.test');
            await page.getByRole('button', { name: 'Confirmar reserva' }).click();
            await page.waitForURL('**/reserva/*');
            await expect(page.getByText('Confirmada')).toBeVisible();

            await Staff.enter(page, Scenarios.url('demo'), '/painel/reservas');
            await page.getByRole('link', { name: `Ver no salão a mesa de ${guest}` }).click();
            await expect(page.getByRole('heading', { name: guest })).toBeVisible();
            await page.getByRole('button', { name: 'Sentar', exact: true }).click();
            await expect(page.getByText('Grupo na mesa.')).toBeVisible();
            await expect(page.locator('[aria-pressed=true][data-table-id]')).toHaveAttribute('data-state', 'seated');
            await page.getByRole('button', { name: 'Liberar mesa' }).click();
            await expect(page.getByText('Mesa liberada.')).toBeVisible();
        });

        test('cancelar pelo link', async ({ page }) => {
            page.on('dialog', (dialog) => dialog.accept());

            await page.goto('/reservar');
            await page.getByRole('button', { name: 'Confirmar reserva' }).waitFor();
            await page.locator('input[name=startSlot]').last().check();
            await page.getByLabel('Nome', { exact: true }).fill(`Desiste ${width}`);
            await page.getByLabel('Telefone').fill(`(00) 00000-${width.toString().padStart(4, '0')}`);
            await page.getByRole('button', { name: 'Confirmar reserva' }).click();
            await page.waitForURL('**/reserva/*');
            await page.getByRole('button', { name: 'Cancelar reserva' }).click();

            await expect(page.getByRole('heading', { name: 'Reserva cancelada' })).toBeVisible();
            await expect(page.getByRole('link', { name: 'Fazer outra reserva' })).toBeVisible();
        });
    });
}

test('fora do prazo, o link mostra o telefone e não o botão', async ({ page }) => {
    await page.goto(`${Scenarios.url('crowded')}/reserva/e2e-late`);

    await expect(page.getByText('ligue para a casa')).toBeVisible();
    await expect(page.getByRole('link', { name: '(00) 0000-0000' })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Cancelar reserva' })).toHaveCount(0);
});

test('o tema muda sem script e fica para a próxima página', async ({ browser }) => {
    const context = await browser.newContext({ javaScriptEnabled: false });
    const page = await context.newPage();

    await page.goto('/reservar');
    await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark');
    await page.getByRole('button', { name: 'Tema claro' }).click();
    await expect(page.locator('html')).toHaveAttribute('data-theme', 'light');
    await page.goto('/painel/entrar');
    await expect(page.locator('html')).toHaveAttribute('data-theme', 'light');
    await context.close();
});
