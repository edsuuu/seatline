import { expect, test as base } from '@playwright/test';

export { expect };

// Todo teste cai com violação de CSP, erro de console ou exceção na página.
export const test = base.extend<{ problems: string[] }>({
    problems: [
        async ({ page }, use) => {
            const problems: string[] = [];
            page.on('console', (message) => {
                if (message.type() === 'error') {
                    problems.push(`console: ${message.text()}`);
                }
            });
            // O Livewire cancela a consulta que ficou velha e, se a resposta já vinha chegando, não trata o cancelamento.
            page.on('pageerror', (error) => {
                if (!error.message.startsWith('The operation was aborted')) {
                    problems.push(`page: ${error.message}`);
                }
            });
            await page.addInitScript(() => {
                document.addEventListener('securitypolicyviolation', (event) => {
                    console.error(`CSP ${event.effectiveDirective}: ${event.blockedURI} ${event.sourceFile}:${event.lineNumber}`);
                });
            });

            await use(problems);

            expect(problems).toEqual([]);
        },
        { auto: true },
    ],
});
