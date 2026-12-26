import type { Page } from '@playwright/test';
import { Matrix } from './support/matrix';
import { Staff } from './support/staff';
import { expect, test } from './support/test';

const expectNoSidewaysScroll = async (page: Page): Promise<void> => {
    expect(await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)).toBeLessThanOrEqual(0);
};

for (const width of Matrix.flowWidths) {
    test.describe(`${width} px`, () => {
        test.use({ viewport: { width, height: Matrix.heights[width] } });

        test('reservar, sentar e liberar', async ({ page, browserName }) => {
            const guest = `Grupo ${browserName} ${width}`;

            await page.goto('/reservar');
            await expectNoSidewaysScroll(page);
            const updated = page.waitForResponse('**/livewire-*/update');
            await page.getByLabel('Pessoas').fill('3');
            await updated;
            const time = page.getByRole('group', { name: 'Jantar' }).getByRole('radio').first();
            await time.check();
            await page.getByLabel('Nome').fill(guest);
            await page.getByLabel('E-mail').fill('grupo@example.test');
            await page.getByRole('button', { name: 'Confirmar reserva' }).click();

            await page.waitForURL('**/reserva/*');
            await expect(page.getByText('Confirmada')).toBeVisible();
            await expect(page.getByText(guest)).toBeVisible();
            await expectNoSidewaysScroll(page);

            await Staff.enter(page);
            await expectNoSidewaysScroll(page);
            await page.getByRole('button', { name: `Sentar ${guest}` }).click();
            await expect(page.getByText('Grupo na mesa.')).toBeVisible();
            await expect(page.getByText('ocupada há 0 min')).toBeVisible();
            await page.getByRole('button', { name: `Liberar a mesa de ${guest}` }).click();
            await expect(page.getByText('Mesa liberada.')).toBeVisible();
            await expect(page.getByText(guest)).toHaveCount(0);
        });

        test('arrastar a mesa em SVG com csp_safe', async ({ page }) => {
            await page.goto('/prototipo/arrastar');
            const table = page.getByTestId('table');
            const saved = page.getByTestId('saved');
            await expect(table).toHaveAttribute('transform', 'translate(40 40)');

            const box = (await table.boundingBox())!;
            const unit = (await page.locator('.plan').boundingBox())!.width / 400;
            await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
            await page.mouse.down();
            await page.mouse.move(box.x + box.width / 2 + 100 * unit, box.y + box.height / 2 + 50 * unit, { steps: 8 });
            await expect(saved).toHaveText('40,40');
            await page.mouse.up();

            await expect(saved).not.toHaveText('40,40');
            const [x, y] = (await saved.textContent())!.split(',').map(Number);
            expect(Math.abs(x - 140)).toBeLessThanOrEqual(2);
            expect(Math.abs(y - 90)).toBeLessThanOrEqual(2);
            await expect(table).toHaveAttribute('transform', `translate(${x} ${y})`);

            await table.focus();
            await page.keyboard.press('ArrowRight');
            await expect(saved).toHaveText(`${x + 10},${y}`);
            await expect(table).toHaveAttribute('transform', `translate(${x + 10} ${y})`);
        });
    });
}

test('a guarda acusa estilo inline', async ({ page, problems }) => {
    await page.goto('/reservar');
    await page.evaluate(() => document.body.setAttribute('style', 'color: red'));

    await expect.poll(() => problems.length).toBeGreaterThan(0);
    expect(problems.join()).toContain('style-src');
    problems.length = 0;
});
