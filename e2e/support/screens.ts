import type { Page } from '@playwright/test';
import { Scenarios } from './scenarios';
import { Staff } from './staff';

export type Screen = {
    name: string;
    scenario: keyof typeof Scenarios.all;
    address: string;
    isStaff?: boolean;
    isMissing?: boolean;
    prepare?: (page: Page) => Promise<unknown>;
};

const confirmed = async (page: Page, email: string): Promise<void> => {
    await page.locator('input[name=startSlot]').last().check();
    await page.getByLabel('Nome', { exact: true }).fill('Lia Ferro');
    await page.getByLabel('E-mail').fill(email);
    await page.getByRole('button', { name: 'Confirmar reserva' }).click();
};

const selected = async (page: Page, label: string): Promise<void> => {
    await page.locator(`[data-label="${label}"]`).focus();
    await page.keyboard.press('Enter');
    await page.getByRole('heading', { name: `Mesa ${label}` }).waitFor();
};

// No computador a porta já está aberta; no celular ela é a gaveta do rodapé.
const doorOpened = async (page: Page): Promise<void> => {
    const drawer = page.getByRole('button', { name: /^Na porta/ });
    await page.setViewportSize({ width: 375, height: 812 });
    await drawer.click();
    await page.locator('[aria-controls="door-list"][aria-expanded="true"]').waitFor();
};

// Cada tela em cada estado que a pessoa pode ver. O teste de página e as capturas percorrem esta mesma lista.
export class Screens {
    static readonly all: Screen[] = [
        { name: 'reserva', scenario: 'demo', address: '/reservar' },
        {
            name: 'reserva-procurando',
            scenario: 'demo',
            address: '/reservar',
            prepare: async (page) => {
                await page.route('**/livewire-*/update', () => {});
                await page.locator('input[name=partySize]').nth(3).check();
                await page.getByText('Procurando horários livres').waitFor();
            },
        },
        {
            name: 'reserva-incompleta',
            scenario: 'demo',
            address: '/reservar',
            prepare: async (page) => {
                await page.getByRole('button', { name: 'Confirmar reserva' }).click();
                await page.getByText('Diga o nome de quem reserva.').waitFor();
            },
        },
        {
            name: 'reserva-hora-repetida',
            scenario: 'quiet',
            address: '/reservar',
            prepare: async (page) => {
                await page.getByRole('radio', { name: '01:15 depois de o relógio voltar' }).check();
                await page.getByRole('heading', { name: '01:15 (depois de o relógio voltar)' }).waitFor();
            },
        },
        {
            name: 'reserva-sem-vaga',
            scenario: 'quiet',
            address: '/reservar',
            prepare: async (page) => {
                await page.getByRole('radio', { name: '5 pessoas' }).check();
                await page.getByRole('heading', { name: 'Nenhum horário livre' }).waitFor();
            },
        },
        { name: 'reserva-casa-fechada', scenario: 'fresh', address: '/reservar' },
        {
            name: 'reserva-limite',
            scenario: 'crowded',
            address: '/reservar',
            prepare: async (page) => {
                await confirmed(page, 'limite@example.test');
                await page.getByText('o máximo pelo link').waitFor();
            },
        },
        { name: 'pagina-da-reserva', scenario: 'crowded', address: '/reserva/e2e-active' },
        { name: 'pagina-da-reserva-fora-do-prazo', scenario: 'crowded', address: '/reserva/e2e-late' },
        { name: 'pagina-da-reserva-cancelada', scenario: 'crowded', address: '/reserva/e2e-cancelled' },
        { name: 'fila-entrar', scenario: 'demo', address: '/fila' },
        {
            name: 'fila-entrar-incompleta',
            scenario: 'demo',
            address: '/fila',
            prepare: async (page) => {
                await page.getByRole('button', { name: 'Entrar na fila' }).click();
                await page.getByText('Diga seu nome').waitFor();
            },
        },
        { name: 'fila-casa-fechada', scenario: 'fresh', address: '/fila' },
        { name: 'fila-esperando', scenario: 'line', address: '/fila/e2e-waiting' },
        { name: 'fila-estimativa-inicial', scenario: 'line', address: '/fila/e2e-initial' },
        { name: 'fila-chamado', scenario: 'line', address: '/fila/e2e-called' },
        { name: 'fila-tolerancia-vencida', scenario: 'line', address: '/fila/e2e-expired' },
        { name: 'fila-nao-veio', scenario: 'line', address: '/fila/e2e-missed' },
        { name: 'fila-saiu', scenario: 'line', address: '/fila/e2e-left' },
        { name: 'fila-tirado', scenario: 'line', address: '/fila/e2e-removed' },
        { name: 'fila-sentado', scenario: 'line', address: '/fila/e2e-seated' },
        { name: 'fila-link-invalido', scenario: 'line', address: '/fila/link-que-nao-existe', isMissing: true },
        { name: 'pagina-que-nao-existe', scenario: 'demo', address: '/nao-existe', isMissing: true },
        { name: 'entrar', scenario: 'demo', address: '/painel/entrar' },
        {
            name: 'entrar-recusado',
            scenario: 'demo',
            address: '/painel/entrar',
            prepare: async (page) => {
                await page.getByRole('button', { name: 'Entrar' }).click();
                await page.getByText('Digite a senha.').waitFor();
            },
        },
        { name: 'salao-sem-mesas', scenario: 'fresh', address: '/painel', isStaff: true },
        { name: 'salao-vazio', scenario: 'quiet', address: '/painel', isStaff: true },
        { name: 'salao-12-mesas', scenario: 'demo', address: '/painel', isStaff: true },
        { name: 'salao-60-mesas', scenario: 'crowded', address: '/painel', isStaff: true },
        { name: 'salao-mesa-atrasada', scenario: 'crowded', address: '/painel', isStaff: true, prepare: (page) => selected(page, '5') },
        {
            name: 'salao-aviso-aberto',
            scenario: 'crowded',
            address: '/painel?mesa=5',
            isStaff: true,
            prepare: async (page) => {
                await page.setViewportSize({ width: 375, height: 812 });
                await page.getByRole('button', { name: 'Mesa 1 passou do previsto' }).click();
                await page.locator('[aria-controls="alerts"][aria-expanded="true"]').waitFor();
            },
        },
        {
            name: 'salao-aviso-e-porta',
            scenario: 'crowded',
            address: '/painel',
            isStaff: true,
            prepare: doorOpened,
        },
        { name: 'salao-mesa-livre', scenario: 'crowded', address: '/painel', isStaff: true, prepare: (page) => selected(page, '14') },
        { name: 'salao-fila-40', scenario: 'line', address: '/painel', isStaff: true, prepare: doorOpened },
        { name: 'salao-fila-3', scenario: 'demo', address: '/painel', isStaff: true, prepare: doorOpened },
        { name: 'salao-fila-vazia', scenario: 'quiet', address: '/painel', isStaff: true, prepare: doorOpened },
        { name: 'salao-mesa-chamada', scenario: 'line', address: '/painel', isStaff: true, prepare: (page) => selected(page, '5') },
        { name: 'salao-chamar-da-mesa', scenario: 'line', address: '/painel', isStaff: true, prepare: (page) => selected(page, '12') },
        {
            name: 'salao-codigo-do-grupo',
            scenario: 'line',
            address: '/painel',
            isStaff: true,
            prepare: async (page) => {
                await doorOpened(page);
                await page.getByRole('button', { name: /Posição 3/ }).click();
                await page.getByRole('button', { name: 'Código', exact: true }).click();
                await page.getByRole('img', { name: /Código QR/ }).waitFor();
            },
        },
        {
            name: 'salao-incluir-grupo',
            scenario: 'demo',
            address: '/painel',
            isStaff: true,
            prepare: async (page) => {
                await doorOpened(page);
                await page.getByRole('button', { name: 'Incluir grupo' }).click();
                await page.getByLabel('Nome do grupo').waitFor();
            },
        },
        {
            name: 'salao-outra-hora',
            scenario: 'crowded',
            address: '/painel',
            isStaff: true,
            prepare: async (page) => {
                await page.getByLabel('Hora mostrada na planta').press('PageUp');
                await page.getByRole('button', { name: 'Voltar para agora' }).waitFor();
            },
        },
        {
            name: 'salao-menu-da-casa',
            scenario: 'demo',
            address: '/painel',
            isStaff: true,
            prepare: (page) => page.locator('.house > summary').click(),
        },
        { name: 'reservas-vazio', scenario: 'quiet', address: '/painel/reservas', isStaff: true },
        { name: 'reservas-200', scenario: 'crowded', address: '/painel/reservas', isStaff: true },
        { name: 'reservas-atrasadas', scenario: 'crowded', address: '/painel/reservas?estado=late', isStaff: true },
        {
            name: 'reservas-alterar',
            scenario: 'crowded',
            address: '/painel/reservas?estado=late',
            isStaff: true,
            prepare: async (page) => {
                await page.getByRole('button', { name: /^Alterar a reserva/ }).first().click();
                await page.getByLabel('Mover para').waitFor();
            },
        },
        {
            name: 'criar-reserva',
            scenario: 'demo',
            address: '/painel/reservas/nova',
            isStaff: true,
            prepare: async (page) => {
                await page.locator('input[name=startSlot]').first().check();
                await page.getByLabel('Mesa', { exact: true }).locator('option').nth(1).waitFor({ state: 'attached' });
            },
        },
        { name: 'relatorio', scenario: 'demo', address: '/painel/relatorio', isStaff: true },
        { name: 'relatorio-vazio', scenario: 'quiet', address: '/painel/relatorio', isStaff: true },
        {
            name: 'relatorio-aviso-aberto',
            scenario: 'line',
            address: '/painel/relatorio',
            isStaff: true,
            prepare: async (page) => {
                await page.getByRole('button', { name: /^Ver texto do aviso/ }).first().click();
                await page.getByRole('button', { name: /^Fechar texto/ }).waitFor();
            },
        },
        { name: 'bloqueios-vazio', scenario: 'quiet', address: '/painel/reservas/bloqueios', isStaff: true },
        {
            name: 'bloqueios-com-reservas',
            scenario: 'line',
            address: '/painel/reservas/bloqueios',
            isStaff: true,
            prepare: async (page) => {
                await page.getByRole('button', { name: 'Ver as reservas' }).click();
                await page.getByRole('link', { name: /^Ver o dia da reserva/ }).first().waitFor();
            },
        },
        { name: 'ajustes', scenario: 'demo', address: '/painel/ajustes', isStaff: true },
        { name: 'ajustes-sem-turno', scenario: 'fresh', address: '/painel/ajustes', isStaff: true },
        {
            name: 'ajustes-recusados',
            scenario: 'demo',
            address: '/painel/ajustes',
            isStaff: true,
            prepare: async (page) => {
                await page.getByRole('button', { name: 'Salvar turno' }).click();
                await page.getByText('Dê um nome ao turno').waitFor();
            },
        },
        { name: 'cartaz-da-porta', scenario: 'demo', address: '/painel/porta', isStaff: true },
        { name: 'editor-sem-mesas', scenario: 'fresh', address: '/painel/planta', isStaff: true },
        { name: 'editor', scenario: 'demo', address: '/painel/planta', isStaff: true },
        {
            name: 'editor-juncao',
            scenario: 'demo',
            address: '/painel/planta',
            isStaff: true,
            prepare: async (page) => {
                await selected(page, '4');
                await page.getByRole('button', { name: 'Juntar com outra mesa' }).click();
                await page.locator('[data-label="5"]').focus();
                await page.keyboard.press('Enter');
                await page.getByText('Escolhidas: 4 + 5').waitFor();
            },
        },
        {
            name: 'editor-mesa-com-reserva',
            scenario: 'crowded',
            address: '/painel/planta',
            isStaff: true,
            prepare: async (page) => {
                await selected(page, '5');
                await page.getByRole('button', { name: 'Tirar de uso', exact: true }).first().click();
                await page.getByText('Esta mesa tem reserva marcada.').waitFor();
            },
        },
        { name: 'componentes', scenario: 'demo', address: '/design-system' },
    ];

    static async open(page: Page, screen: Screen, theme: 'dark' | 'light'): Promise<void> {
        const base = Scenarios.url(screen.scenario);
        await page.context().addCookies([{ name: 'theme', value: theme, url: base }]);
        if (screen.isStaff) {
            await Staff.enter(page, base, screen.address);
        } else {
            await page.goto(base + screen.address);
        }
        await screen.prepare?.(page);
        await page.evaluate(() => document.fonts.ready);
    }
}
