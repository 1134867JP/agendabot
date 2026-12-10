import { expect, test, type Page } from '@playwright/test';

const EMAIL = process.env.E2E_EMAIL ?? 'e2e@agendou.test';
const SENHA = process.env.E2E_PASSWORD ?? 'senha-e2e-agendou';

async function entrar(page: Page) {
    await page.goto('/login');
    await page.locator('#email').fill(EMAIL);
    await page.locator('#password').fill(SENHA);
    await page.locator('button[type="submit"]').click();
    await page.waitForURL(/\/painel/);
}

const celular = (page: Page) => (page.viewportSize()?.width ?? 1440) < 1024;

/**
 * Avança a agenda `dias` para a frente e pula o domingo (a barbearia de
 * demonstração fecha). Longe de hoje para não bater com os horários da demonstração.
 */
async function irParaDiaLivre(page: Page, dias: number) {
    const proximo = page.getByRole('button', { name: 'Próximo dia' }).filter({ visible: true }).first();
    if (!celular(page)) await page.getByRole('button', { name: 'Dia', exact: true }).click();
    for (let i = 0; i < dias; i++) await proximo.click();
    const titulo = celular(page)
        ? page.getByRole('button', { name: /de \p{L}+$/u }).filter({ visible: true }).first()
        : page.getByText(/^\p{L}{3}\., \d+ de/u);
    if (/^dom/i.test((await titulo.textContent()) ?? '')) await proximo.click();
}

async function preencherCliente(page: Page, nome: string) {
    const dialogo = page.getByRole('dialog');
    await dialogo.getByLabel('Cliente').fill(nome);
    await dialogo.getByLabel('Telefone').fill('54999990000');
    await dialogo.getByRole('button', { name: 'Confirmar' }).click();
    await expect(dialogo).toBeHidden();
}

test.describe('agenda', () => {
    test('cria agendamento pela agenda', async ({ page }, info) => {
        await entrar(page);
        await page.goto('/painel/agenda');
        await irParaDiaLivre(page, info.project.name === 'celular' ? 16 : 15);

        if (celular(page)) {
            // No celular o "+" da barra de baixo abre o agendamento no dia da tela.
            await page.getByRole('button', { name: 'Novo agendamento neste dia' }).click();
        } else {
            await page.getByRole('button', { name: 'Novo agendamento' }).click();
        }

        const nome = `Cliente E2E ${info.project.name} ${Date.now()}`;
        await expect(page.getByRole('dialog').getByText(/às 09:00/)).toBeVisible();
        await preencherCliente(page, nome);

        await expect(page.getByText(nome).filter({ visible: true }).first()).toBeVisible();
    });

    test('bloqueia um horário e libera de novo', async ({ page }, info) => {
        await entrar(page);
        await page.goto('/painel/agenda');
        await irParaDiaLivre(page, info.project.name === 'celular' ? 19 : 18);

        await page.getByRole('button', { name: celular(page) ? 'Bloquear horário' : 'Bloquear', exact: true }).filter({ visible: true }).first().click();
        const dialogo = page.getByRole('dialog');
        await dialogo.getByLabel('Motivo').fill('Reunião E2E');
        await dialogo.getByRole('button', { name: 'Bloquear', exact: true }).click();
        await expect(dialogo).toBeHidden();

        const bloqueio = page.locator('[data-evento-agenda="bloqueio"]').filter({ visible: true }).first();
        await expect(bloqueio).toBeVisible();
        await bloqueio.click();

        page.once('dialog', confirmacao => confirmacao.accept());
        await page.getByRole('button', { name: 'Remover bloqueio' }).click();
        await expect(page.locator('[data-evento-agenda="bloqueio"]').filter({ visible: true })).toHaveCount(0);
    });
});
