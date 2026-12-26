import type { Browser, Page } from '@playwright/test';
import { Matrix } from './support/matrix';
import { Scenarios } from './support/scenarios';
import { Staff } from './support/staff';
import { expect, test } from './support/test';

const porch = Scenarios.url('porch');

// O celular do cliente é outro navegador: não divide sessão com o da recepção.
const phone = async (browser: Browser, javaScriptEnabled = true): Promise<Page> =>
    (await browser.newContext({ viewport: { width: 320, height: 640 }, locale: 'pt-BR', javaScriptEnabled })).newPage();

const join = async (page: Page, name: string, people: number): Promise<void> => {
    await page.goto(`${porch}/fila`);
    await page.getByRole('radio', { name: people === 1 ? '1 pessoa' : `${people} pessoas` }).check();
    await page.getByLabel('Seu nome').fill(name);
    await page.getByRole('button', { name: 'Entrar na fila' }).click();
    await page.waitForURL('**/fila/*');
    await expect(page.getByRole('img', { name: /^Posição \d+$/ })).toBeVisible();
};

for (const width of Matrix.flowWidths) {
    test.describe(`${width} px`, () => {
        test.use({ viewport: { width, height: Matrix.heights[width] } });

        const openDoor = async (page: Page): Promise<void> => {
            await Staff.enter(page, porch, '/painel', 'recepcao');
            if (width < 1024) {
                await page.getByRole('button', { name: /^Na porta/ }).click();
            }
            await expect(page.getByRole('heading', { name: 'Fila de espera' })).toBeVisible();
        };

        test('da porta à mesa: entra, é chamado e senta, e a página do cliente acompanha sozinha', async ({ page, browser }) => {
            test.setTimeout(60_000);
            const guest = `Casal ${width}`;
            const client = await phone(browser);
            await join(client, guest, 2);
            await expect(client.getByText(/\d+ a \d+ min/)).toBeVisible();
            await expect(client.getByText('Um grupo menor pode ser chamado antes')).toBeVisible();
            await expect(client.getByText('estimativa inicial')).toBeVisible();

            await openDoor(page);
            await page.getByRole('button', { name: new RegExp(`^Chamar para a mesa .+: ${guest}$`) }).click();
            await expect(page.getByText('Grupo chamado.')).toBeVisible();
            await expect(page.locator('[data-state="called"]')).toHaveCount(1);

            await expect(client.getByRole('heading', { name: 'Sua mesa está pronta' })).toBeVisible({ timeout: 15_000 });
            await expect(client.getByRole('img', { name: 'Faltam 10 minutos' })).toBeVisible();

            await page.getByRole('button', { name: `Sentar ${guest}` }).click();
            await expect(page.getByText('Grupo na mesa.')).toBeVisible();
            await expect(client.getByRole('heading', { name: 'Seu grupo já está na mesa' })).toBeVisible({ timeout: 15_000 });
            await client.context().close();
        });

        test('chamar pela mesa livre da planta e desfazer', async ({ page, browser }) => {
            const guest = `Quarteto ${width}`;
            const client = await phone(browser);
            await join(client, guest, 4);

            await Staff.enter(page, porch, '/painel', 'recepcao');
            const label = '7';
            await page.locator(`[data-label="${label}"]`).focus();
            await page.keyboard.press('Enter');
            await expect(page.getByText('O próximo que cabe é')).toContainText(guest);
            await page.getByRole('button', { name: `Chamar ${guest}` }).click();
            await expect(page.locator(`[data-label="${label}"]`)).toHaveAttribute('data-state', 'called');
            await expect(page.locator(`[data-label="${label}"]`)).toHaveAttribute('aria-label', /10 min para chegar, chamada/);

            await page.getByRole('button', { name: `Desfazer a chamada de ${guest}` }).click();
            await expect(page.locator(`[data-label="${label}"]`)).toHaveAttribute('data-state', 'free');

            client.on('dialog', (dialog) => dialog.accept());
            await client.getByRole('button', { name: 'Sair da fila' }).click();
            await expect(client.getByRole('heading', { name: 'Você saiu da fila' })).toBeVisible();
            await expect(client.getByRole('link', { name: 'Entrar na fila de novo' })).toBeVisible();
            await client.context().close();
        });

        test('a recepção inclui um grupo, mostra o código e tira da fila', async ({ page }) => {
            const guest = `Sem celular ${width}`;
            page.on('dialog', (dialog) => dialog.accept());
            await openDoor(page);
            await page.getByRole('button', { name: 'Incluir grupo' }).click();
            await page.getByLabel('Nome do grupo').fill(guest);
            await page.getByLabel('Pessoas').fill('3');
            await page.getByRole('button', { name: 'Pôr na fila' }).click();
            await expect(page.getByRole('img', { name: 'Código QR da página deste grupo na fila' })).toBeInViewport();

            const address = await page.getByRole('link', { name: 'Abrir a página do grupo' }).getAttribute('href');
            expect(address).toMatch(new RegExp(`^${porch}/fila/[A-Za-z0-9_-]{43}$`));

            await page.getByRole('button', { name: 'Tirar da fila', exact: true }).click();
            await expect(page.getByText('Grupo tirado da fila.')).toBeVisible();
            await page.goto(address!);
            await expect(page.getByRole('heading', { name: 'Seu grupo não está mais na fila' })).toBeVisible();
        });
    });
}

test('sem JavaScript a página mostra o estado e o botão de atualizar', async ({ browser }) => {
    const client = await phone(browser, false);
    await client.goto(`${Scenarios.url('line')}/fila/e2e-waiting`);
    await expect(client.getByRole('img', { name: /^Posição \d+$/ })).toBeVisible();
    await expect(client.getByText(/\d+ a \d+ min/)).toBeVisible();

    await client.getByRole('link', { name: 'Atualizar' }).click();
    await expect(client).toHaveURL(/\/fila\/e2e-waiting$/);
    await expect(client.getByRole('heading', { name: 'Sua posição na fila' })).toBeVisible();

    await client.goto(`${Scenarios.url('line')}/fila/e2e-called`);
    await expect(client.getByRole('heading', { name: 'Sua mesa está pronta' })).toBeVisible();
    await client.context().close();
});

test('a posição é o maior texto da página em 320 px', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 640 });
    await page.goto(`${Scenarios.url('line')}/fila/e2e-waiting`);
    const heights = await page.evaluate(() => {
        const position = document.querySelector('main svg text')!.getBoundingClientRect().height;
        const others = [...document.querySelectorAll('main h1, main h2, main p, main dd')].map((element) => parseFloat(getComputedStyle(element).fontSize));

        return { position, largest: Math.max(...others) };
    });

    expect(heights.position).toBeGreaterThan(heights.largest * 1.5);
});

test('link inválido responde como página que não existe, sem mandar o endereço adiante', async ({ page, problems }) => {
    const base = Scenarios.url('line');
    const wrong = await page.goto(`${base}/fila/link-que-nao-existe`);
    const wrongText = await page.locator('main').innerText();
    const missing = await page.goto(`${base}/nao-existe`);

    expect([wrong!.status(), missing!.status()]).toEqual([404, 404]);
    expect(wrongText).toBe(await page.locator('main').innerText());
    expect(wrong!.headers()['x-robots-tag']).toContain('noindex');
    expect(wrong!.headers()['referrer-policy']).toBe('no-referrer');
    // O navegador anota no console as próprias respostas 404.
    problems.length = 0;
});

test('a recepção recebe 403 em bloqueios e ajustes', async ({ page, problems }) => {
    await Staff.enter(page, porch, '/painel', 'recepcao');
    for (const address of ['/painel/reservas/bloqueios', '/painel/ajustes']) {
        const response = await page.goto(porch + address);
        expect(response!.status()).toBe(403);
    }
    problems.length = 0;
});

test('na impressão, o cartaz sai sozinho e em papel claro', async ({ page }) => {
    await Staff.enter(page, Scenarios.url('demo'), '/painel/porta');
    await page.emulateMedia({ media: 'print' });

    await expect(page.getByRole('button', { name: 'Imprimir' })).toBeHidden();
    await expect(page.getByRole('navigation', { name: 'Vistas do painel' })).toBeHidden();
    await expect(page.getByRole('img', { name: 'Código QR para entrar na fila' })).toBeVisible();
});
