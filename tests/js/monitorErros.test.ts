import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { __reiniciarMonitorErros, iniciarMonitorErros, MAX_RELATOS, reportarErro } from '@/lib/monitorErros';

let beacon: ReturnType<typeof vi.fn>;

async function corpo(chamada: number) {
    return JSON.parse(await (beacon.mock.calls[chamada][1] as Blob).text());
}

beforeEach(() => {
    __reiniciarMonitorErros();
    beacon = vi.fn(() => true);
    Object.defineProperty(navigator, 'sendBeacon', { value: beacon, configurable: true });
    window.history.replaceState({}, '', '/painel/agenda?data=2026-12-09');
});

afterEach(() => vi.unstubAllGlobals());

describe('monitor de erros do navegador', () => {
    it('envia por sendBeacon só o caminho da página, sem a query', async () => {
        const erro = new TypeError("Cannot read properties of undefined (reading 'nome')");

        expect(reportarErro(erro, 'react', { componenteStack: '\n    at DetalheModal' })).toBe(true);

        expect(beacon).toHaveBeenCalledWith('/erros-frontend', expect.any(Blob));
        const enviado = await corpo(0);
        expect(enviado).toMatchObject({
            origem: 'react',
            mensagem: "TypeError: Cannot read properties of undefined (reading 'nome')",
            componente_stack: '\n    at DetalheModal',
            url: '/painel/agenda',
        });
        expect(enviado.stack).toContain('TypeError');
    });

    it('não repete o mesmo erro e para depois do limite', () => {
        const erro = new Error('sempre o mesmo');
        reportarErro(erro, 'janela');
        reportarErro(erro, 'janela');
        expect(beacon).toHaveBeenCalledTimes(1);

        for (let i = 0; i < MAX_RELATOS + 5; i++) reportarErro(new Error(`erro ${i}`), 'janela');
        expect(beacon).toHaveBeenCalledTimes(MAX_RELATOS);
    });

    it('sem sendBeacon usa fetch com keepalive', () => {
        Object.defineProperty(navigator, 'sendBeacon', { value: undefined, configurable: true });
        const fetchMock = vi.fn(async () => new Response(null, { status: 204 }));
        vi.stubGlobal('fetch', fetchMock);

        reportarErro('algo deu errado', 'promessa');

        expect(fetchMock).toHaveBeenCalledWith('/erros-frontend', expect.objectContaining({ method: 'POST', keepalive: true }));
    });

    it('captura erros soltos da janela e promessas rejeitadas', async () => {
        iniciarMonitorErros();

        window.dispatchEvent(new ErrorEvent('error', { error: new Error('quebrou no clique'), message: 'quebrou no clique' }));
        const rejeicao = new Event('unhandledrejection') as Event & { reason: unknown };
        rejeicao.reason = new Error('promessa sem catch');
        window.dispatchEvent(rejeicao);
        // Falha ao carregar uma imagem: não é erro de script.
        window.dispatchEvent(new Event('error'));

        expect(beacon).toHaveBeenCalledTimes(2);
        expect((await corpo(0)).origem).toBe('janela');
        expect((await corpo(1))).toMatchObject({ origem: 'promessa', mensagem: 'Error: promessa sem catch' });
    });
});
