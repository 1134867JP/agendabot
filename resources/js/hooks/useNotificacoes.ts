import { useEffect, useRef, useState, useCallback } from 'react';
import { usePage } from '@inertiajs/react';
import { PageProps } from '@/types';

export interface ConversaPreview {
    id: number;
    nome: string;
    telefone: string;
    preview: string;
    tipo: string;
    remetente: string;
    em: string | null;
}

/** Horário de hoje cujo cliente não respondeu SIM/NÃO ao lembrete. */
export interface SemConfirmacaoPreview {
    id: number;
    cliente_nome: string;
    hora: string;
}

export interface Notificacoes {
    conversas_nao_lidas: number;
    preview: ConversaPreview[];
    sem_confirmacao?: SemConfirmacaoPreview[];
    ultima_conversa_id: number | null;
    ultima_mensagem_id: number | null;
    ultima_mensagem_em: string | null;
}

interface UseNotificacoesReturn {
    conversasNaoLidas: number;
    conversasPreview: ConversaPreview[];
    semConfirmacao: SemConfirmacaoPreview[];
    novaMensagem: boolean;
    ultimaConversaId: number | null;
    resetarNovaMensagem: () => void;
}

export const INTERVALO_MS = 5000;
/** Aba em segundo plano: consulta rara e sem conexão aberta no servidor. */
export const INTERVALO_OCULTA_MS = 60000;
/** Falhas seguidas do stream antes de desistir dele até recarregar a página. */
const MAX_FALHAS_SSE = 3;

// ─── Fonte única por aba ─────────────────────────────────────────────────────
// Todos os componentes que usam o hook dividem a mesma conexão: um stream SSE
// quando o servidor permite, senão polling. Fecha quando ninguém mais ouve.

type Ouvinte = (dados: Notificacoes) => void;

const ouvintes = new Set<Ouvinte>();
let ultimo: Notificacoes | null = null;
let encerrar: (() => void) | null = null;
let falhasSse = 0;

function publicar(dados: Notificacoes) {
    ultimo = dados;
    ouvintes.forEach(ouvinte => ouvinte(dados));
}

async function buscarUmaVez(): Promise<void> {
    try {
        const res = await fetch(route('tenant.conversas.notificacoes'), {
            credentials: 'include',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        if (res.ok) publicar(await res.json());
    } catch {
        // A tela continua funcional se uma consulta de atualização falhar.
    }
}

function iniciar(usarSse: boolean): () => void {
    let parado = false;
    let fonte: EventSource | null = null;
    let timer: ReturnType<typeof setTimeout> | null = null;

    const limparTimer = () => {
        if (timer) clearTimeout(timer);
        timer = null;
    };
    const fecharFonte = () => {
        fonte?.close();
        fonte = null;
    };
    const oculta = () => typeof document !== 'undefined' && document.visibilityState === 'hidden';
    const podeSse = () => usarSse && typeof EventSource !== 'undefined' && falhasSse < MAX_FALHAS_SSE;

    const agendarPolling = () => {
        limparTimer();
        timer = setTimeout(async () => {
            await buscarUmaVez();
            if (!parado && !fonte) agendarPolling();
        }, oculta() ? INTERVALO_OCULTA_MS : INTERVALO_MS);
    };

    const abrirSse = () => {
        limparTimer();
        fecharFonte();
        const atual = new EventSource(route('tenant.conversas.eventos'), { withCredentials: true });
        fonte = atual;
        atual.addEventListener('notificacoes', evento => {
            falhasSse = 0;
            try {
                publicar(JSON.parse((evento as MessageEvent<string>).data));
            } catch {
                // Mensagem malformada: espera a próxima.
            }
        });
        atual.onerror = () => {
            // Fim normal do ciclo: o navegador reconecta sozinho (CONNECTING).
            // CLOSED = servidor recusou (204/erro): volta ao polling.
            if (atual.readyState !== EventSource.CLOSED || fonte !== atual) return;
            fonte = null;
            falhasSse++;
            if (parado) return;
            void buscarUmaVez();
            if (podeSse() && !oculta()) timer = setTimeout(abrirSse, INTERVALO_MS);
            else agendarPolling();
        };
    };

    const ligar = () => {
        if (podeSse() && !oculta()) abrirSse();
        else {
            void buscarUmaVez();
            agendarPolling();
        }
    };

    const aoMudarVisibilidade = () => {
        if (parado) return;
        fecharFonte();
        limparTimer();
        if (oculta()) agendarPolling();
        else ligar();
    };

    ligar();
    document.addEventListener('visibilitychange', aoMudarVisibilidade);

    return () => {
        parado = true;
        limparTimer();
        fecharFonte();
        document.removeEventListener('visibilitychange', aoMudarVisibilidade);
    };
}

function assinar(ouvinte: Ouvinte, usarSse: boolean): () => void {
    ouvintes.add(ouvinte);
    if (ultimo) ouvinte(ultimo);
    if (!encerrar) encerrar = iniciar(usarSse);

    return () => {
        ouvintes.delete(ouvinte);
        if (ouvintes.size === 0 && encerrar) {
            encerrar();
            encerrar = null;
        }
    };
}

/** Só para testes: volta o módulo ao estado inicial. */
export function __reiniciarNotificacoes() {
    encerrar?.();
    encerrar = null;
    ouvintes.clear();
    ultimo = null;
    falhasSse = 0;
}

// ─── Hook ────────────────────────────────────────────────────────────────────

export function useNotificacoes(ativo: boolean): UseNotificacoesReturn {
    const usarSse = usePage<PageProps<{ tempoRealSse?: boolean }>>().props.tempoRealSse ?? false;
    const [conversasNaoLidas, setConversasNaoLidas] = useState(0);
    const [conversasPreview, setConversasPreview] = useState<ConversaPreview[]>([]);
    const [semConfirmacao, setSemConfirmacao] = useState<SemConfirmacaoPreview[]>([]);
    const [novaMensagem, setNovaMensagem] = useState(false);
    const [ultimaConversaId, setUltimaConversaId] = useState<number | null>(null);
    const assinaturaAnteriorRef = useRef<string | null>(null);

    const resetarNovaMensagem = useCallback(() => setNovaMensagem(false), []);

    useEffect(() => {
        if (!ativo) return;

        return assinar(data => {
            const ultimaId = data.ultima_conversa_id ?? null;
            const assinatura = `${data.ultima_mensagem_id ?? ''}:${ultimaId ?? ''}:${data.ultima_mensagem_em ?? ''}`;

            setConversasNaoLidas(data.conversas_nao_lidas ?? 0);
            setConversasPreview(data.preview ?? []);
            setSemConfirmacao(data.sem_confirmacao ?? []);
            setUltimaConversaId(ultimaId);

            // O total de não lidas pode permanecer igual quando uma conversa aberta
            // recebe mensagem. A assinatura da mensagem mais recente detecta esse caso.
            if (assinaturaAnteriorRef.current !== null && assinatura !== assinaturaAnteriorRef.current) {
                setNovaMensagem(true);
            }
            assinaturaAnteriorRef.current = assinatura;
        }, usarSse);
    }, [ativo, usarSse]);

    return {
        conversasNaoLidas,
        conversasPreview,
        semConfirmacao,
        novaMensagem,
        ultimaConversaId,
        resetarNovaMensagem,
    };
}
