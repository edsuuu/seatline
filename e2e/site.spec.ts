import type { Page } from '@playwright/test';
import { readFileSync } from 'node:fs';
import { pathToFileURL } from 'node:url';
import { LayoutChecks } from './support/layout-checks';
import { Matrix } from './support/matrix';
import { Scenarios } from './support/scenarios';
import { expect, test } from './support/test';

type Step = { time: string; tables: Record<string, [string, string]>; joins: string[]; queue: { name: string }[] };

const steps: Step[] = JSON.parse(readFileSync('site/media/night.json', 'utf8')).steps;
const clockOf = (page: Page) => page.getByRole('slider', { name: 'Hora da noite' });

const openWith = async (page: Page, theme: 'dark' | 'light'): Promise<void> => {
    await page.goto(Scenarios.site);
    await clockOf(page).waitFor();
    if (theme === 'light') {
        await page.getByRole('checkbox', { name: 'Tema claro' }).check();
    }
    await page.evaluate(() => document.fonts.ready);
};

const expectNight = async (page: Page, time: string): Promise<void> => {
    const { tables, joins, queue } = steps.find((step) => step.time === time)!;
    await expect(page.locator('[data-clock-label]')).toHaveText(time);
    const shown = await page.locator('.stage [data-table]').evaluateAll((items) =>
        items.map((item) => [(item as SVGElement).dataset.table, [(item as SVGElement).dataset.state, item.querySelector('.sign')!.textContent]]),
    );
    expect(Object.fromEntries(shown)).toEqual(tables);
    expect(await page.locator('.join:not([data-hidden])').evaluateAll((lines) => lines.map((line) => (line as SVGElement).dataset.join))).toEqual(joins);
    expect(await page.locator('.queue strong').allTextContents()).toEqual(queue.map(({ name }) => name));
};

for (const theme of Matrix.themes) {
    test(`a página cabe em todas as larguras, tema ${theme === 'dark' ? 'escuro' : 'claro'}`, async ({ page }) => {
        test.setTimeout(120_000);
        await openWith(page, theme);

        const found: string[] = [];
        for (const width of Matrix.widths) {
            await page.setViewportSize({ width, height: Matrix.heights[width] });
            for (const reducedMotion of Matrix.motions) {
                await page.emulateMedia({ reducedMotion });
                found.push(...(await LayoutChecks.geometry(page)).map((problem) => `${width} px, ${reducedMotion}: ${problem}`));
            }
            found.push(...(await LayoutChecks.accessibility(page)).map((problem) => `${width} px, axe: ${problem}`));

            const [plan, viewport] = [await page.locator('.stage').boundingBox(), page.viewportSize()!];
            if (plan!.y + 176 > viewport.height || plan!.height < 170) {
                found.push(`${width} px: a planta não está na primeira dobra`);
            }
        }

        expect(found).toEqual([]);
    });

    test(`imagens e vídeo abrem, tema ${theme === 'dark' ? 'escuro' : 'claro'}`, async ({ page }) => {
        await openWith(page, theme);
        for (const image of await page.locator('img:visible').all()) {
            await image.scrollIntoViewIfNeeded();
            await expect.poll(() => image.evaluate((element: HTMLImageElement) => element.naturalWidth)).toBeGreaterThan(300);
        }
        const film = page.locator('video');
        await film.scrollIntoViewIfNeeded();
        await expect.poll(() => film.evaluate((element: HTMLVideoElement) => element.videoWidth)).toBe(1280);
        expect(await film.evaluate((element: HTMLVideoElement) => element.duration)).toBeGreaterThan(5);
    });
}

test('arrastar o relógio acende e apaga as mesas da noite gravada', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await openWith(page, 'dark');
    await expectNight(page, '21:10');

    const clock = clockOf(page);
    const box = (await clock.boundingBox())!;
    const xOf = (index: number): number => box.x + 14 + ((box.width - 28) * index) / (steps.length - 1);
    await page.mouse.move(xOf(13), box.y + box.height / 2);
    await page.mouse.down();
    await page.mouse.move(xOf(4), box.y + box.height / 2, { steps: 5 });
    await expectNight(page, '19:40');
    await page.mouse.move(xOf(27), box.y + box.height / 2, { steps: 8 });
    await expectNight(page, '23:30');
    await page.mouse.up();
    await expect(page.locator('#floor-summary')).toHaveText('12 livres.');
});

test('o relógio anda pelo teclado e diz a hora em palavras', async ({ page }) => {
    await openWith(page, 'dark');
    const clock = clockOf(page);
    await clock.press('ArrowLeft');
    await expectNight(page, '21:00');
    await expect(clock).toHaveAttribute('aria-valuetext', '21 horas');
    await clock.press('PageDown');
    await expectNight(page, '20:00');
    await clock.press('PageUp');
    await clock.press('PageUp');
    await clock.press('PageUp');
    await expectNight(page, '23:00');
    await clock.press('PageUp');
    await expectNight(page, '23:30');
});

test('no celular a fila é uma gaveta e a planta anda por botão', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 812 });
    await openWith(page, 'dark');
    await expect(page.locator('.queue')).toBeHidden();
    await page.getByText('5 na fila').click();
    await expect(page.locator('.queue li').first()).toBeVisible();

    const area = page.locator('.plan-scroll');
    await page.getByRole('button', { name: 'Andar para a direita' }).click();
    await expect.poll(() => area.evaluate((element) => element.scrollLeft)).toBeGreaterThan(50);
    const plan = (await area.boundingBox())!;
    expect((await page.getByRole('group', { name: 'Andar pela planta' }).boundingBox())!.y).toBeGreaterThanOrEqual(plan.y + plan.height - 1);
});

test('o tema escolhido fica para a próxima visita', async ({ page }) => {
    await openWith(page, 'light');
    await page.reload();
    await expect(page.getByRole('checkbox', { name: 'Tema claro' })).toBeChecked();
    expect(await page.evaluate(() => getComputedStyle(document.body).backgroundColor)).toBe('rgb(247, 245, 238)');
});

test('nenhum pedido sai para outro domínio', async ({ page }) => {
    const strangers: string[] = [];
    page.on('request', (request) => {
        // O WebKit põe os ícones do controle de vídeo em blob: da própria página.
        if (!request.url().replace('blob:', '').startsWith(Scenarios.site)) {
            strangers.push(request.url());
        }
    });
    await openWith(page, 'dark');
    for (const section of await page.locator('main > section, footer').all()) {
        await section.scrollIntoViewIfNeeded();
    }
    // Esperar a rede parar não serve: o Firefox pode deixar o vídeo baixando aos poucos, sem fim.
    await page.evaluate(() => document.fonts.ready);
    await expect.poll(() => page.evaluate(() => [...document.images].every((image) => image.complete || image.getClientRects().length === 0))).toBe(true);
    expect(strangers).toEqual([]);
});

test('sem JavaScript o conteúdo está todo lá, com a planta das 21:10', async ({ browser }) => {
    for (const width of Matrix.widths) {
        const page = await (await browser.newContext({ javaScriptEnabled: false, viewport: { width, height: Matrix.heights[width] } })).newPage();
        await page.goto(Scenarios.site);
        await expect(page.locator('[data-clock-label]')).toHaveText('21:10');
        await expect(page.locator('.stage [data-state="seated"]')).toHaveCount(10);
        await expect(page.getByText('Noel')).toBeVisible();
        await expect(clockOf(page)).toBeHidden();
        for (const name of ['Reserva', 'Fila de espera', 'A mesa vira', 'Relatório da noite', '23h30']) {
            await expect(page.getByRole('heading', { name, exact: true })).toBeVisible();
        }
        // A troca de tema é só CSS.
        await page.getByRole('checkbox', { name: 'Tema claro' }).check();
        await expect(page.locator('body')).toHaveCSS('background-color', 'rgb(247, 245, 238)');
        await page.context().close();
    }
});

test('aberta direto do disco, a página continua com estilo e conteúdo', async ({ page, problems }) => {
    await page.goto(pathToFileURL('site/index.html').href);
    await expect(page.locator('body')).toHaveCSS('background-color', 'rgb(14, 31, 24)');
    await expect(page.getByRole('heading', { name: 'Seatline' })).toBeVisible();
    // Do disco, o navegador recusa módulo e fetch e anota isso no console: a página fica como sem JavaScript.
    problems.length = 0;
});
