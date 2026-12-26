import type { Page } from '@playwright/test';
import { Matrix } from '../support/matrix';
import { Scenarios } from '../support/scenarios';
import { test } from '../support/test';

// Print da página inteira só carrega as imagens preguiçosas se alguém passar por elas.
const passThrough = async (page: Page): Promise<void> => {
    for (const image of await page.locator('img:visible').all()) {
        await image.scrollIntoViewIfNeeded();
        await image.evaluate((element: HTMLImageElement) => element.decode().catch(() => {}));
    }
    await page.evaluate(() => scrollTo({ top: 0, behavior: 'instant' }));
};

for (const width of Matrix.widths) {
    test(`a página do projeto a ${width} px`, async ({ page, browser }) => {
        test.setTimeout(90_000);
        await page.setViewportSize({ width, height: Matrix.heights[width] });
        for (const theme of Matrix.themes) {
            await page.goto(Scenarios.site);
            await page.getByRole('checkbox', { name: 'Tema claro' }).setChecked(theme === 'light');
            await page.evaluate(() => document.fonts.ready);
            await passThrough(page);
            await page.screenshot({ path: `test-results/page/${width}-${theme}-fold.png` });
            await page.screenshot({ path: `test-results/page/${width}-${theme}-full.png`, fullPage: true });
        }

        const clock = page.getByRole('slider', { name: 'Hora da noite' });
        for (const [key, name] of [['Home', '1900'], ['End', '2330']]) {
            await clock.press(key);
            await page.waitForTimeout(200);
            await page.screenshot({ path: `test-results/page/${width}-light-${name}.png` });
        }

        const still = await (await browser.newContext({ javaScriptEnabled: false, viewport: { width, height: Matrix.heights[width] } })).newPage();
        await still.goto(Scenarios.site);
        await still.waitForLoadState('networkidle');
        await still.screenshot({ path: `test-results/page/${width}-without-js.png` });
        await still.context().close();
    });
}
