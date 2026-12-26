import type { Page } from '@playwright/test';

export class Staff {
    static async enter(page: Page): Promise<void> {
        await page.goto('/painel');
        await page.getByLabel('E-mail').fill('gerente@example.test');
        await page.getByLabel('Senha').fill(process.env.E2E_PASSWORD ?? '');
        await page.getByRole('button', { name: 'Entrar' }).click();
        await page.waitForURL('**/painel');
    }
}
