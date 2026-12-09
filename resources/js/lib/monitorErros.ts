/**
 * Envia erros de JavaScript ao servidor (tela "Erros do navegador" do super
 * admin): falhas do React (AppErrorBoundary), erros soltos da janela e
 * promessas rejeitadas sem tratamento.
 */

export type OrigemErro = 'react' | 'janela' | 'promessa';

export interface RelatoErro {
    origem: OrigemErro;
    mensagem: string;
    stack?: string | null;
    componente_stack?: string | null;
    url: string;
}

const ENDPOINT = '/erros-frontend';
/** Por carregamento de página: um laço de erro não vira uma enxurrada. */
export const MAX_RELATOS = 10;

const enviados = new Set<string>();
let total = 0;

function mensagemDe(erro: unknown): string {
    if (erro instanceof Error) return `${erro.name}: ${erro.message}`;
    if (typeof erro === 'string') return erro;
    try {
        return JSON.stringify(erro) ?? String(erro);
    } catch {
        return String(erro);
    }
}

export function reportarErro(erro: unknown, origem: OrigemErro, extra: { componenteStack?: string | null } = {}): boolean {
    if (typeof window === 'undefined') return false;

    const relato: RelatoErro = {
        origem,
        mensagem: mensagemDe(erro).slice(0, 2000),
        stack: erro instanceof Error ? (erro.stack ?? null)?.slice(0, 20000) ?? null : null,
        componente_stack: extra.componenteStack?.slice(0, 20000) ?? null,
        url: window.location.pathname,
    };

    const chave = `${relato.origem}|${relato.mensagem}|${relato.stack?.split('\n')[1] ?? ''}`;
    if (enviados.has(chave) || total >= MAX_RELATOS) return false;
    enviados.add(chave);
    total++;

    const corpo = JSON.stringify(relato);
    try {
        // sendBeacon sobrevive à troca/fechamento da página.
        if (navigator.sendBeacon?.(ENDPOINT, new Blob([corpo], { type: 'text/plain' }))) return true;
    } catch {
        // cai para o fetch
    }
    void fetch(ENDPOINT, {
        method: 'POST',
        body: corpo,
        keepalive: true,
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
    }).catch(() => undefined);

    return true;
}

let iniciado = false;

export function iniciarMonitorErros(): void {
    if (iniciado || typeof window === 'undefined') return;
    iniciado = true;

    window.addEventListener('error', evento => {
        // Recurso que falhou ao carregar (img/script) não tem `error`: ignora.
        if (!(evento instanceof ErrorEvent) || (!evento.error && !evento.message)) return;
        reportarErro(evento.error ?? evento.message, 'janela');
    });

    window.addEventListener('unhandledrejection', evento => {
        reportarErro(evento.reason, 'promessa');
    });
}

/** Só para testes. */
export function __reiniciarMonitorErros(): void {
    enviados.clear();
    total = 0;
}
