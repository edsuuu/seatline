import { defineConfig, devices } from '@playwright/test';
import { randomBytes } from 'node:crypto';
import { mkdtempSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

// Este arquivo é relido em cada processo do Playwright: o que é sorteado fica no ambiente, que todos herdam.
process.env.E2E_DIRECTORY ??= mkdtempSync(join(tmpdir(), 'seatline-e2e-'));
process.env.E2E_PASSWORD ??= randomBytes(12).toString('hex');
process.env.E2E_APP_KEY ??= `base64:${randomBytes(32).toString('base64')}`;

const port = Number(process.env.E2E_PORT ?? 4372);
const database = join(process.env.E2E_DIRECTORY, 'e2e.sqlite');

export default defineConfig({
    testDir: 'e2e',
    outputDir: 'test-results',
    fullyParallel: false,
    forbidOnly: Boolean(process.env.CI),
    retries: 0,
    workers: 2,
    timeout: 30_000,
    reporter: process.env.CI ? [['list'], ['html', { open: 'never' }]] : 'list',
    use: {
        baseURL: `http://127.0.0.1:${port}`,
        locale: 'pt-BR',
        timezoneId: 'America/Sao_Paulo',
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
    },
    projects: [
        { name: 'chromium', testIgnore: 'media/**', use: devices['Desktop Chrome'] },
        { name: 'firefox', testIgnore: 'media/**', use: devices['Desktop Firefox'] },
        { name: 'webkit', testIgnore: 'media/**', use: devices['Desktop Safari'] },
        { name: 'media', testMatch: 'media/**/*.spec.ts', use: devices['Desktop Chrome'] },
    ],
    webServer: {
        // Sem artisan serve: ele põe o servidor em outro grupo de processos, e o Playwright não consegue encerrar.
        command: `touch '${database}' && php artisan migrate --force --seed && cd public && exec php -S 127.0.0.1:${port} ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`,
        url: `http://127.0.0.1:${port}/up`,
        reuseExistingServer: false,
        stdout: 'ignore',
        stderr: 'pipe',
        env: {
            APP_ENV: 'testing',
            APP_KEY: process.env.E2E_APP_KEY,
            APP_URL: `http://127.0.0.1:${port}`,
            DB_CONNECTION: 'sqlite',
            DB_DATABASE: database,
            PHP_CLI_SERVER_WORKERS: '4',
            // Sexta, 13/11/2026, 19:00 em São Paulo. Tem de ficar no passado: com o relógio à frente do real, o
            // arquivo de sessão pareceria vencido. Por isso também o cookie de sessão não leva validade.
            SEATLINE_FAKE_NOW: '2026-11-13T19:00:00-03:00',
            SEATLINE_DEMO_PASSWORD: process.env.E2E_PASSWORD,
            SESSION_EXPIRE_ON_CLOSE: 'true',
        },
    },
});
