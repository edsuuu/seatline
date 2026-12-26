import { defineConfig, devices } from '@playwright/test';
import { randomBytes } from 'node:crypto';
import { mkdtempSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { Scenarios, type Scenario } from './e2e/support/scenarios';

// Este arquivo é relido em cada processo do Playwright: o que é sorteado fica no ambiente, que todos herdam.
process.env.E2E_DIRECTORY ??= mkdtempSync(join(tmpdir(), 'seatline-e2e-'));
process.env.E2E_PASSWORD ??= randomBytes(12).toString('hex');
process.env.E2E_APP_KEY ??= `base64:${randomBytes(32).toString('base64')}`;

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
        baseURL: Scenarios.url('demo'),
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
    webServer: [...Object.entries(Scenarios.all).map(([name, { port, now, seeder, isRunning }]: [string, Scenario]) => {
        const database = join(process.env.E2E_DIRECTORY!, `${name}.sqlite`);
        const schedule = isRunning ? '(php artisan schedule:work > /dev/null 2>&1 &) &&' : '';

        return {
            // Sem artisan serve: ele põe o servidor em outro grupo de processos, e o Playwright não consegue encerrar.
            command: `touch '${database}' && php artisan migrate --force --seed --seeder='Database\\Seeders\\${seeder}' && ${schedule} cd public && exec php -S 127.0.0.1:${port} ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`,
            url: `http://127.0.0.1:${port}/up`,
            reuseExistingServer: false,
            stdout: 'ignore' as const,
            stderr: 'pipe' as const,
            env: {
                APP_ENV: 'testing',
                APP_KEY: process.env.E2E_APP_KEY!,
                APP_URL: `http://127.0.0.1:${port}`,
                DB_CONNECTION: 'sqlite',
                DB_DATABASE: database,
                PHP_CLI_SERVER_WORKERS: '3',
                // Tem de ficar no passado: com o relógio à frente do real, o arquivo de sessão pareceria vencido. Por
                // isso também o cookie de sessão não leva validade.
                [isRunning ? 'SEATLINE_DEMO_START' : 'SEATLINE_FAKE_NOW']: now,
                SEATLINE_DEMO_PASSWORD: process.env.E2E_PASSWORD!,
                SESSION_EXPIRE_ON_CLOSE: 'true',
            },
        };
    }), {
        command: 'php -S 127.0.0.1:4374 -t site',
        url: Scenarios.site,
        reuseExistingServer: false,
        stdout: 'ignore',
        stderr: 'ignore',
        env: { PHP_CLI_SERVER_WORKERS: '3' },
    }],
});
