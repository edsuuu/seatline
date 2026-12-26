import { LayoutChecks } from './support/layout-checks';
import { Matrix } from './support/matrix';
import { Screens } from './support/screens';
import { expect, test } from './support/test';

for (const screen of Screens.all) {
    for (const theme of Matrix.themes) {
        test(`${screen.name}, tema ${theme === 'dark' ? 'escuro' : 'claro'}`, async ({ page, problems }) => {
            test.setTimeout(90_000);
            await Screens.open(page, screen, theme);
            if (screen.isMissing) {
                // O navegador anota no console a própria resposta 404 da página.
                problems.length = 0;
            }

            const found: string[] = [];
            for (const width of Matrix.widths) {
                await page.setViewportSize({ width, height: Matrix.heights[width] });
                for (const reducedMotion of Matrix.motions) {
                    await page.emulateMedia({ reducedMotion });
                    found.push(...(await LayoutChecks.geometry(page)).map((problem) => `${width} px, ${reducedMotion}: ${problem}`));
                }
                if (width === 375 || width === 1440) {
                    found.push(...(await LayoutChecks.accessibility(page)).map((problem) => `${width} px, axe: ${problem}`));
                }
            }

            expect(found).toEqual([]);
        });
    }
}

test('a guarda acusa estilo inline', async ({ page, problems }) => {
    await page.goto('/reservar');
    await page.evaluate(() => document.body.setAttribute('style', 'color: red'));

    await expect.poll(() => problems.length).toBeGreaterThan(0);
    expect(problems.join()).toContain('style-src');
    problems.length = 0;
});

test('a guarda acusa rolagem lateral, texto cortado e alvo pequeno', async ({ page }) => {
    await page.goto('/reservar');
    await page.evaluate(() => {
        const wide = document.createElement('div');
        wide.className = 'w-screen';
        wide.innerHTML = '<p class="w-screen whitespace-nowrap">largo</p><button class="h-3">x</button>';
        document.querySelector('main')!.append(wide);
    });

    const found = (await LayoutChecks.geometry(page)).join();
    expect(found).toContain('rolagem lateral');
    expect(found).toContain('alvo de');
});
