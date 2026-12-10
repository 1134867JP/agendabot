import { expect, test } from '@playwright/test';

/** Páginas públicas: nada pode vazar para o lado no celular. */
const PAGINAS = ['/', '/precos', '/para/clinicas', '/para/barbearias', '/para/esteticas', '/para/quadras', '/termos', '/privacidade', '/login', '/cadastro', '/barbearia-do-joao-demo'];

test.describe('site público', () => {
    test('nenhuma página rola para o lado', async ({ page }) => {
        const erros: string[] = [];
        page.on('pageerror', erro => erros.push(erro.message));

        for (const largura of [320, 390]) {
            await page.setViewportSize({ width: largura, height: 760 });
            for (const caminho of PAGINAS) {
                await page.goto(caminho);
                const sobra = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
                expect(sobra, `${caminho} a ${largura}px`).toBeLessThanOrEqual(0);
            }
        }

        expect(erros).toEqual([]);
    });

    test('menu ☰ abre, leva à seção e fecha', async ({ page }, info) => {
        test.skip(info.project.name !== 'celular', 'o ☰ só existe no celular');

        await page.goto('/');
        await page.getByRole('button', { name: 'Abrir menu' }).click();
        const menu = page.locator('#menu-celular');
        await expect(menu).toBeVisible();

        await menu.getByRole('link', { name: 'Como funciona' }).click();
        await expect(menu).toBeHidden();
        await expect(page.locator('#como-funciona')).toBeInViewport();
    });
});
