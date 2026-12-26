import { Matrix } from '../support/matrix';
import { Staff } from '../support/staff';
import { test } from '../support/test';

for (const width of Matrix.widths) {
    for (const theme of Matrix.themes) {
        test(`telas do fio em ${width} px, ${theme}`, async ({ page }) => {
            await page.setViewportSize({ width, height: Matrix.heights[width] });
            await page.emulateMedia({ colorScheme: theme, reducedMotion: 'reduce' });
            const shoot = async (name: string): Promise<void> => {
                await page.screenshot({ path: `test-results/screens/${name}-${width}-${theme}.png`, fullPage: true });
            };

            await page.goto('/reservar');
            await shoot('booking');
            await page.goto('/painel/entrar');
            await shoot('login');
            await Staff.enter(page);
            await shoot('floor');
            await page.goto('/prototipo/arrastar');
            await shoot('drag');
        });
    }
}
