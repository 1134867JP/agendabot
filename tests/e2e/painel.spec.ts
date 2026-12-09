import { expect, test, type Page } from '@playwright/test';

const EMAIL = process.env.E2E_EMAIL ?? 'e2e@agendou.test';
const SENHA = process.env.E2E_PASSWORD ?? 'senha-e2e-agendou';

/** Guarda erros de JavaScript da página para falhar o teste no fim. */
function vigiarErros(page: Page): string[] {
    const erros: string[] = [];
    page.on('pageerror', erro => erros.push(`pageerror: ${erro.message}`));
    page.on('console', msg => {
        if (msg.type() === 'error' && !/Failed to load resource/.test(msg.text())) erros.push(`console: ${msg.text()}`);
    });
    return erros;
}

async function entrar(page: Page) {
    await page.goto('/login');
    await page.locator('#email').fill(EMAIL);
    await page.locator('#password').fill(SENHA);
    await page.locator('button[type="submit"]').click();
    await page.waitForURL(/\/painel/);
}

test.describe('painel do estabelecimento', () => {
    test('telas principais abrem sem erro', async ({ page }) => {
        const erros = vigiarErros(page);
        await entrar(page);

        for (const caminho of ['/painel/agenda', '/painel/agendamentos', '/painel/conversas', '/painel/clientes', '/painel/comissoes', '/painel/pacotes']) {
            await page.goto(caminho);
            await expect(page.locator('main')).toBeVisible();
            await page.waitForLoadState('load');
        }

        expect(erros).toEqual([]);
    });

    test('painel recebe atualizações pelo stream de tempo real', async ({ page }) => {
        const erros = vigiarErros(page);
        await entrar(page);

        const stream = page.waitForResponse(r => r.url().includes('/painel/conversas/eventos'));
        await page.goto('/painel/agenda');
        const resposta = await stream;

        expect(resposta.status()).toBe(200);
        expect(resposta.headers()['content-type']).toContain('text/event-stream');
        // O sino mostra as conversas não lidas da demonstração sem depender do polling.
        await expect(page.getByRole('link', { name: /Conversas \d+/ }).filter({ visible: true }).first()).toBeVisible();
        expect(erros).toEqual([]);
    });

    test('lista e agenda mostram os atendimentos e abrem o detalhe', async ({ page }) => {
        const erros = vigiarErros(page);
        await entrar(page);

        await page.goto('/painel/agendamentos');
        await expect(page.getByText(/Corte|Barba/).filter({ visible: true }).first()).toBeVisible();

        await page.goto('/painel/agenda');
        // A barbearia de demonstração fecha no domingo: avança até um dia com atendimentos.
        const evento = page.locator('[data-evento-agenda="agendamento"]').filter({ visible: true }).first();
        for (let i = 0; i < 3; i++) {
            // O stream de tempo real mantém a rede ocupada: espera o evento, não o "networkidle".
            if (await evento.waitFor({ timeout: 4000 }).then(() => true, () => false)) break;
            await page.getByRole('button', { name: 'Próximo dia' }).filter({ visible: true }).first().click();
        }
        await expect(evento).toBeVisible();
        await evento.click();
        await expect(page.getByRole('dialog')).toBeVisible();

        expect(erros).toEqual([]);
    });

    test('cria um pacote e vende na ficha do cliente', async ({ page }) => {
        const erros = vigiarErros(page);
        await entrar(page);

        await page.goto('/painel/pacotes');
        await page.getByRole('button', { name: '+ Novo pacote' }).click();
        await page.getByLabel('Nome *').fill('4 cortes E2E');
        await page.getByLabel('Sessões *').fill('4');
        await page.getByLabel('Valor do pacote (R$) *').fill('140');
        await page.getByRole('button', { name: 'Criar pacote' }).click();
        await expect(page.getByText('4 cortes E2E').first()).toBeVisible();

        await page.goto('/painel/clientes');
        await page.getByRole('button', { name: /Rafael Souza/ }).click();
        await page.waitForURL(/\/painel\/clientes\/\d+/);
        await page.getByRole('button', { name: 'Vender pacote' }).click();
        await page.getByRole('button', { name: 'Registrar' }).click();
        await expect(page.getByText(/4 de 4 sessões/).first()).toBeVisible();

        expect(erros).toEqual([]);
    });
});
