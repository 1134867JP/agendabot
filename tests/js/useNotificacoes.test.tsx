import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { act, renderHook } from '@testing-library/react';

let tempoRealSse = true;
vi.mock('@inertiajs/react', () => ({ usePage: () => ({ props: { tempoRealSse } }) }));

import { __reiniciarNotificacoes, INTERVALO_MS, useNotificacoes } from '@/hooks/useNotificacoes';

class FakeEventSource {
    static CONNECTING = 0;
    static OPEN = 1;
    static CLOSED = 2;
    static instancias: FakeEventSource[] = [];
    readyState = FakeEventSource.OPEN;
    onerror: (() => void) | null = null;
    private ouvintes: Record<string, ((e: MessageEvent) => void)[]> = {};

    constructor(public url: string) {
        FakeEventSource.instancias.push(this);
    }
    addEventListener(tipo: string, fn: (e: MessageEvent) => void) {
        (this.ouvintes[tipo] ??= []).push(fn);
    }
    close() {
        this.readyState = FakeEventSource.CLOSED;
    }
    emitir(dados: object) {
        this.ouvintes.notificacoes?.forEach(fn => fn({ data: JSON.stringify(dados) } as MessageEvent));
    }
    falhar() {
        this.readyState = FakeEventSource.CLOSED;
        this.onerror?.();
    }
    static abertas() {
        return FakeEventSource.instancias.filter(i => i.readyState !== FakeEventSource.CLOSED);
    }
}

const dados = (naoLidas: number, ultimaMensagem: number) => ({
    conversas_nao_lidas: naoLidas, preview: [], sem_confirmacao: [],
    ultima_conversa_id: 1, ultima_mensagem_id: ultimaMensagem, ultima_mensagem_em: null,
});

let fetchMock: ReturnType<typeof vi.fn>;

beforeEach(() => {
    vi.useFakeTimers();
    tempoRealSse = true;
    FakeEventSource.instancias = [];
    vi.stubGlobal('EventSource', FakeEventSource);
    fetchMock = vi.fn(async () => ({ ok: true, json: async () => dados(2, 10) }));
    vi.stubGlobal('fetch', fetchMock);
    Object.defineProperty(document, 'visibilityState', { value: 'visible', configurable: true });
});

afterEach(() => {
    __reiniciarNotificacoes();
    vi.unstubAllGlobals();
    vi.useRealTimers();
});

describe('useNotificacoes', () => {
    it('componentes da mesma aba dividem um único stream', () => {
        const a = renderHook(() => useNotificacoes(true));
        const b = renderHook(() => useNotificacoes(true));

        expect(FakeEventSource.abertas()).toHaveLength(1);
        expect(FakeEventSource.instancias[0].url).toBe('/tenant.conversas.eventos');

        act(() => FakeEventSource.instancias[0].emitir(dados(3, 10)));
        expect(a.result.current.conversasNaoLidas).toBe(3);
        expect(b.result.current.conversasNaoLidas).toBe(3);
        expect(fetchMock).not.toHaveBeenCalled();

        a.unmount();
        expect(FakeEventSource.abertas()).toHaveLength(1);
        b.unmount();
        expect(FakeEventSource.abertas()).toHaveLength(0);
    });

    it('avisa nova mensagem quando a última mensagem muda', () => {
        const { result } = renderHook(() => useNotificacoes(true));
        const fonte = FakeEventSource.instancias[0];

        act(() => fonte.emitir(dados(1, 10)));
        expect(result.current.novaMensagem).toBe(false);

        act(() => fonte.emitir(dados(1, 11)));
        expect(result.current.novaMensagem).toBe(true);

        act(() => result.current.resetarNovaMensagem());
        expect(result.current.novaMensagem).toBe(false);
    });

    it('volta ao polling quando o servidor recusa o stream', async () => {
        renderHook(() => useNotificacoes(true));

        for (let i = 0; i < 3; i++) {
            await act(async () => FakeEventSource.instancias.at(-1)!.falhar());
            await act(async () => { await vi.advanceTimersByTimeAsync(INTERVALO_MS); });
        }
        const conexoes = FakeEventSource.instancias.length;
        const consultas = fetchMock.mock.calls.length;

        await act(async () => { await vi.advanceTimersByTimeAsync(INTERVALO_MS * 2); });

        expect(conexoes).toBe(3);
        expect(FakeEventSource.instancias).toHaveLength(3);
        expect(fetchMock.mock.calls.length).toBeGreaterThanOrEqual(consultas + 2);
        expect(fetchMock).toHaveBeenCalledWith('/tenant.conversas.notificacoes', expect.anything());
    });

    it('com o tempo real desligado usa polling a cada 5s', async () => {
        tempoRealSse = false;
        const { result } = renderHook(() => useNotificacoes(true));
        await act(async () => { await vi.advanceTimersByTimeAsync(0); });

        expect(FakeEventSource.instancias).toHaveLength(0);
        expect(result.current.conversasNaoLidas).toBe(2);

        await act(async () => { await vi.advanceTimersByTimeAsync(INTERVALO_MS); });
        expect(fetchMock).toHaveBeenCalledTimes(2);
    });

    it('fecha o stream com a aba em segundo plano e reabre ao voltar', async () => {
        renderHook(() => useNotificacoes(true));
        expect(FakeEventSource.abertas()).toHaveLength(1);

        Object.defineProperty(document, 'visibilityState', { value: 'hidden', configurable: true });
        act(() => { document.dispatchEvent(new Event('visibilitychange')); });
        expect(FakeEventSource.abertas()).toHaveLength(0);

        Object.defineProperty(document, 'visibilityState', { value: 'visible', configurable: true });
        act(() => { document.dispatchEvent(new Event('visibilitychange')); });
        expect(FakeEventSource.abertas()).toHaveLength(1);
    });

    it('não faz nada quando inativo', () => {
        renderHook(() => useNotificacoes(false));
        expect(FakeEventSource.instancias).toHaveLength(0);
        expect(fetchMock).not.toHaveBeenCalled();
    });
});
