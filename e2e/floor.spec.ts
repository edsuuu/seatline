import type { Locator, Page } from '@playwright/test';
import { Matrix } from './support/matrix';
import { Scenarios } from './support/scenarios';
import { Staff } from './support/staff';
import { expect, test } from './support/test';

const table = (page: Page, label: string): Locator => page.locator(`[data-label="${label}"]`);
const activeLabel = (page: Page): Promise<string | undefined> => page.evaluate(() => (document.activeElement as SVGElement | null)?.dataset.label);
const placeOf = async (piece: Locator): Promise<number[]> => ((await piece.getAttribute('transform')) ?? '').match(/-?\d+/g)!.map(Number);

test('as 60 mesas são alcançadas por Tab e por setas', async ({ page }) => {
    test.setTimeout(60_000);
    await Staff.enter(page, Scenarios.url('crowded'));

    await table(page, '1').focus();
    const byTab = new Set<string | undefined>([await activeLabel(page)]);
    for (let step = 1; step < 60; step++) {
        await page.keyboard.press('Tab');
        byTab.add(await activeLabel(page));
    }
    byTab.delete(undefined);
    expect(byTab.size).toBe(60);

    await table(page, '1').focus();
    const byArrows = new Set<string | undefined>([await activeLabel(page)]);
    for (let row = 0; row < 6; row++) {
        for (let step = 0; step < 9; step++) {
            await page.keyboard.press(row % 2 === 0 ? 'ArrowRight' : 'ArrowLeft');
            byArrows.add(await activeLabel(page));
        }
        await page.keyboard.press('ArrowDown');
        byArrows.add(await activeLabel(page));
    }
    expect(byArrows.size).toBe(60);
});

test('abrir e fechar a ficha da mesa pelo teclado devolve o foco', async ({ page }) => {
    await Staff.enter(page, Scenarios.url('crowded'));
    await table(page, '5').focus();
    await page.keyboard.press('Enter');
    await expect(page.getByRole('heading', { name: 'Mesa 5' })).toBeFocused();
    await expect(page.getByText('Já faltou 2 vezes')).toBeVisible();

    await page.getByRole('button', { name: 'Voltar para a porta' }).press('Enter');
    await expect(table(page, '5')).toBeFocused();
});

test('o relógio da noite anda por setas, por página e arrastado', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await Staff.enter(page, Scenarios.url('crowded'));
    const clock = page.getByLabel('Hora mostrada na planta');
    const label = page.getByRole('status').filter({ hasText: ':' });

    await expect(clock).toHaveAttribute('aria-valuetext', 'Agora, 20:05');
    await clock.press('PageUp');
    await expect(clock).toHaveAttribute('aria-valuetext', '21 horas');
    await clock.press('ArrowRight');
    await expect(clock).toHaveAttribute('aria-valuetext', '21 horas e 10 minutos');
    await expect(label).toHaveText('21:10');
    await expect(table(page, '4')).toHaveAttribute('aria-label', /ocupada, reserva das 21:00/);
    await expect(table(page, '14')).toHaveAttribute('data-state', 'free');

    // A atualização de cada 5 s não pode devolver a planta para agora.
    await page.waitForResponse('**/livewire-*/update');
    await expect(table(page, '4')).toHaveAttribute('data-state', 'seated');

    await clock.press('PageDown');
    await clock.press('PageDown');
    await expect(label).toHaveText('19:10');

    const box = (await clock.boundingBox())!;
    const now = Number(await clock.inputValue()) / Number(await clock.getAttribute('max'));
    await page.mouse.move(box.x + 14 + (box.width - 28) * now, box.y + box.height / 2);
    await page.mouse.down();
    await page.mouse.move(box.x + 14 + ((box.width - 28) * 310) / 420, box.y + box.height / 2, { steps: 6 });
    await expect(label).toHaveText('23:10');
    await expect(table(page, '4')).toHaveAttribute('data-state', 'seated');
    await page.mouse.up();

    await page.getByRole('button', { name: 'Voltar para agora' }).click();
    await expect(table(page, '4')).toHaveAttribute('data-state', 'reserved');
    await expect(label).toHaveText('Agora, 20:05');
});

test('com 60 mesas em 320 px só a planta rola', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 640 });
    await Staff.enter(page, Scenarios.url('crowded'));
    const area = page.locator('[data-plan-scroll]');

    expect(await area.evaluate((element) => [element.scrollWidth > element.clientWidth, element.scrollHeight > element.clientHeight])).toEqual([true, true]);
    await page.getByRole('button', { name: 'Andar para a direita' }).click();
    await expect.poll(() => area.evaluate((element) => element.scrollLeft)).toBeGreaterThan(50);
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);

    // Os botões ficam embaixo da planta, nunca por cima das mesas, e saem quando a gaveta abre.
    const buttons = page.getByRole('group', { name: 'Andar pela planta' });
    const plan = (await area.boundingBox())!;
    expect((await buttons.boundingBox())!.y).toBeGreaterThanOrEqual(plan.y + plan.height - 1);
    await page.getByRole('button', { name: /^Na porta/ }).click();
    await expect(buttons).toHaveCount(0);
});

for (const width of [320, 375] as const) {
    test(`em ${width} px o aviso cabe numa linha, sobram duas fileiras de mesas e ele abre ao toque`, async ({ page }) => {
        await page.setViewportSize({ width, height: Matrix.heights[width] });
        await Staff.enter(page, Scenarios.url('crowded'), '/painel?mesa=5');
        const line = page.getByRole('button', { name: 'Mesa 1 passou do previsto' });
        const visibleRows = (): Promise<number> => page.evaluate(() => {
            const area = document.querySelector('[data-plan-scroll]')!.getBoundingClientRect();
            const rows = [...document.querySelectorAll('.plan .number')].map((number) => number.getBoundingClientRect()).filter(({ top, bottom }) => top >= area.top && bottom <= area.bottom);

            return new Set(rows.map(({ top }) => Math.round(top / 20))).size;
        });

        const drawer = page.getByRole('button', { name: /^Na porta/ });
        for (const open of [() => page.getByRole('heading', { name: 'Mesa 5' }).waitFor(), () => page.getByRole('button', { name: /^Voltar/ }).click().then(() => drawer.click())]) {
            await open();
            await expect(line).toHaveAttribute('aria-expanded', 'false');
            expect((await line.boundingBox())!.height).toBeLessThanOrEqual(46);
            await expect.poll(visibleRows).toBeGreaterThanOrEqual(2);
        }

        await line.click();
        await expect(line).toHaveAttribute('aria-expanded', 'true');
        const moves = page.getByRole('group', { name: 'Avisos do salão' }).getByRole('button', { name: /^Mover a reserva de/ });
        await expect(moves).toHaveCount(3);
        for (const move of await moves.all()) {
            expect((await move.boundingBox())!.height).toBeGreaterThanOrEqual(44);
            // trial confere que o toque chega no botão, sem mover: este cenário só é lido.
            await move.click({ trial: true });
        }
    });
}

test('a recepção não abre a edição da planta', async ({ page, problems }) => {
    await Staff.enter(page, Scenarios.url('crowded'), '/painel', 'recepcao');
    const response = await page.goto(`${Scenarios.url('crowded')}/painel/planta`);

    expect(response?.status()).toBe(403);
    await expect(page.getByRole('heading', { name: 'Acesso só para a gerência' })).toBeVisible();
    // O navegador anota no console a própria resposta 403 da página.
    problems.length = 0;
});

for (const width of Matrix.flowWidths) {
    test.describe(`editor em ${width} px`, () => {
        test.use({ viewport: { width, height: Matrix.heights[width] } });

        test('o que o editor salva é o que o salão mostra', async ({ page }) => {
            const base = Scenarios.url('editor');
            const label = `M${width}`;
            await Staff.enter(page, base, '/painel/planta');
            await page.getByLabel('Nome ou número').fill(label);
            await page.getByText('Quadrada').click();
            await page.getByLabel('Mínimo de lugares').fill('2');
            await page.getByLabel('Máximo de lugares').fill('4');
            await page.getByRole('button', { name: 'Pôr na planta' }).click();
            await expect(page.getByText(`Mesa ${label} salva.`)).toBeVisible();

            const piece = table(page, label);
            const [x, y] = await placeOf(piece);
            await piece.focus();
            const saved = page.waitForResponse('**/livewire-*/update');
            for (const key of ['ArrowRight', 'ArrowRight', 'ArrowRight', 'ArrowDown']) {
                await page.keyboard.press(key);
            }
            await expect(piece).toHaveAttribute('transform', `translate(${x + 30} ${y + 10})`);
            await saved;

            await piece.scrollIntoViewIfNeeded();
            const box = (await piece.boundingBox())!;
            const dropped = page.waitForResponse('**/livewire-*/update');
            await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
            await page.mouse.down();
            await page.mouse.move(box.x + box.width / 2 + 120, box.y + box.height / 2 + 20, { steps: 8 });
            await page.mouse.up();
            await dropped;
            const place = await placeOf(piece);
            expect(place[0]).toBeGreaterThan(x + 40);

            await page.goto(`${base}/painel`);
            await expect(table(page, label)).toHaveAttribute('transform', `translate(${place[0]} ${place[1]})`);
        });
    });
}

test('arrastar a mesa com o dedo', async ({ browser, browserName }) => {
    test.skip(browserName !== 'chromium', 'só o Chromium deixa o teste mandar toques seguidos');
    const context = await browser.newContext({ hasTouch: true, viewport: { width: 375, height: 812 } });
    const page = await context.newPage();
    await Staff.enter(page, Scenarios.url('demo'), '/painel/planta');
    const piece = table(page, '1');
    const [x] = await placeOf(piece);
    const box = (await piece.boundingBox())!;
    const [startX, startY] = [box.x + box.width / 2, box.y + box.height / 2];

    const touch = await context.newCDPSession(page);
    await touch.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [{ x: startX, y: startY }] });
    for (const step of [15, 30, 45, 60]) {
        await touch.send('Input.dispatchTouchEvent', { type: 'touchMove', touchPoints: [{ x: startX + step, y: startY }] });
    }
    const saved = page.waitForResponse('**/livewire-*/update');
    await touch.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] });
    await saved;

    expect((await placeOf(piece))[0]).toBeGreaterThan(x + 40);
    await context.close();
});
