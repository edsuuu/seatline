import { AxeBuilder } from '@axe-core/playwright';
import type { Page } from '@playwright/test';

export class LayoutChecks {
    /** Rolagem lateral, texto cortado e alvo pequeno, medidos na página. */
    static geometry(page: Page): Promise<string[]> {
        return page.evaluate(() => {
            const problems: string[] = [];
            const root = document.documentElement;
            const isMobile = window.innerWidth < 768;
            const nameOf = (element: Element): string =>
                `${element.tagName.toLowerCase()}.${element.getAttribute('class') ?? ''} "${(element.getAttribute('aria-label') ?? element.textContent ?? '').trim().replace(/\s+/g, ' ').slice(0, 40)}"`;
            const isShown = (element: Element): boolean => element.checkVisibility({ visibilityProperty: true }) && element.closest('.sr-only, .bait, [aria-hidden="true"]') === null;
            // A planta rola na área dela: o que passa da borda ali não está perdido.
            const isInPlan = (element: Element): boolean => element.closest('.plan-scroll') !== null;

            if (root.scrollWidth > window.innerWidth) {
                problems.push(`rolagem lateral de ${root.scrollWidth - window.innerWidth} px`);
            }

            const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
            while (walker.nextNode()) {
                const element = walker.currentNode.parentElement!;
                if (walker.currentNode.textContent!.trim() === '' || ['SCRIPT', 'STYLE', 'OPTION'].includes(element.tagName) || !isShown(element)) {
                    continue;
                }

                const range = document.createRange();
                range.selectNodeContents(walker.currentNode);
                const text = range.getBoundingClientRect();
                if (text.width === 0 || getComputedStyle(element).clipPath !== 'none') {
                    continue;
                }
                if (!isInPlan(element) && (text.left < -1 || text.right > window.innerWidth + 1)) {
                    problems.push(`texto fora da tela: ${nameOf(element)}`);
                }
                // Coluna apertada parte o nome no meio da palavra. Endereço e palavra enorme podem partir.
                for (const { 0: word, index } of walker.currentNode.textContent!.matchAll(/(?<![\p{L}@./])\p{L}{2,14}(?![\p{L}@./])/gu)) {
                    range.setStart(walker.currentNode, index);
                    range.setEnd(walker.currentNode, index + word.length);
                    if (new Set([...range.getClientRects()].map(({ top }) => Math.round(top))).size > 1) {
                        problems.push(`palavra partida: ${word} em ${nameOf(element)}`);
                    }
                }
                range.selectNodeContents(walker.currentNode);

                const box = element.closest('button, a.button, th, td, .plate-top, label, summary, legend')?.getBoundingClientRect();
                // A altura medida é a da fonte inteira. Num título de entrelinha justa ela passa da linha sem que a letra passe.
                const spare = 2 + Math.max(0, (range.getClientRects()[0].height - parseFloat(getComputedStyle(element).lineHeight)) / 2 || 0);
                if (box !== undefined && (text.left < box.left - 1 || text.right > box.right + 1 || text.top < box.top - spare || text.bottom > box.bottom + spare)) {
                    problems.push(`texto passa da caixa: ${nameOf(element)}`);
                }
                for (let parent: Element | null = element; parent !== null; parent = parent.parentElement) {
                    const style = getComputedStyle(parent);
                    if (parent instanceof HTMLElement && style.display !== 'inline' && ['hidden', 'clip'].includes(style.overflowX) && parent.scrollWidth > parent.clientWidth + 1) {
                        problems.push(`texto cortado: ${nameOf(parent)}`);
                        break;
                    }
                }
            }

            for (const table of document.querySelectorAll('.plan .dining-table')) {
                const top = table.querySelector('.top')!.getBoundingClientRect();
                for (const text of table.querySelectorAll('text')) {
                    if (text.getBoundingClientRect().width > top.width - 4) {
                        problems.push(`texto passa da mesa: ${nameOf(table)}`);
                    }
                }
            }

            const targets = 'a[href], button, input:not([type=hidden]), select, textarea, summary, [role=button]';
            for (const target of document.querySelectorAll(targets)) {
                if (!isShown(target)) {
                    continue;
                }
                const box = target.getBoundingClientRect();
                if (box.width < 24 || box.height < 24) {
                    problems.push(`alvo de ${box.width.toFixed(0)} por ${box.height.toFixed(0)} px: ${nameOf(target)}`);
                }
                // Link no meio da frase e caixa de marcar dentro de um rótulo alto ficam fora dos 44 px.
                const isInline = target.matches('p a, dd a, label > input');
                if (isMobile && !isInline && box.height < 44) {
                    problems.push(`alvo principal com ${box.height.toFixed(0)} px de altura: ${nameOf(target)}`);
                }
            }

            return [...new Set(problems)];
        });
    }

    /** Regras AA do axe. O contraste dentro do SVG fica com a página de componentes: o axe não enxerga o fill de trás. */
    static async accessibility(page: Page): Promise<string[]> {
        const rules = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).disableRules(['color-contrast']).analyze();
        const contrast = await new AxeBuilder({ page }).withRules(['color-contrast']).exclude('svg').analyze();

        return [...rules.violations, ...contrast.violations].flatMap(({ id, nodes }) => nodes.map((node) => `${id}: ${node.html.slice(0, 160)} ${node.failureSummary?.split('\n')[1] ?? ''}`));
    }
}
