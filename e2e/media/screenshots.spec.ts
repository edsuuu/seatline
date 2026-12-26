import { AxeBuilder } from '@axe-core/playwright';
import { writeFileSync } from 'node:fs';
import { Matrix } from '../support/matrix';
import { Screens } from '../support/screens';
import { test } from '../support/test';

const everyWidth = ['reserva', 'salao-12-mesas', 'salao-60-mesas', 'salao-mesa-atrasada', 'salao-aviso-aberto', 'salao-aviso-e-porta', 'reservas-200', 'reservas-alterar'];

for (const screen of Screens.all) {
    for (const theme of Matrix.themes) {
        test(`${screen.name}, ${theme}`, async ({ page, problems }) => {
            await page.emulateMedia({ reducedMotion: 'reduce' });
            await Screens.open(page, screen, theme);
            if (screen.isMissing) {
                problems.length = 0;
            }

            const usual = screen.name.startsWith('fila-') ? ([320, 375, 768, 1440] as const) : ([375, 768, 1440] as const);
            for (const width of everyWidth.includes(screen.name) ? Matrix.widths : usual) {
                await page.setViewportSize({ width, height: Matrix.heights[width] });
                // As telas longas só se conferem inteiras; a planta e o cartão da fila, como aparecem ao abrir.
                await page.screenshot({ path: `test-results/screens/${screen.name}-${width}-${theme}.png`, fullPage: /^(relatorio|bloqueios|ajustes|reservas-alterar)/.test(screen.name) });
            }

            if (screen.name === 'componentes') {
                const { passes, violations } = await new AxeBuilder({ page }).withRules(['color-contrast']).include('#contrast').analyze();
                const pairs = [...passes, ...violations].flatMap(({ nodes }) => nodes.map((node) => `${node.target.join()} ${JSON.stringify(node.any[0]?.data)}`));
                writeFileSync(`test-results/screens/contrast-${theme}.txt`, pairs.join('\n'));
            }
        });
    }
}
