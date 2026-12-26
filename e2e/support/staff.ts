import type { Page } from '@playwright/test';

export class Staff {
    static async enter(page: Page, base: string, address = '/painel', user: 'gerente' | 'recepcao' = 'gerente'): Promise<void> {
        await page.goto(`${base}/painel/entrar`);
        await page.getByLabel('E-mail').fill(`${user}@example.test`);
        await page.getByLabel('Senha').fill(process.env.E2E_PASSWORD ?? '');
        await page.getByRole('button', { name: 'Entrar' }).click();
        await page.waitForURL('**/painel');
        if (address !== '/painel') {
            await page.goto(base + address);
        }
    }
}
