import { PageProps } from '@/types';

// ─── Types ────────────────────────────────────────────────────────────────────

export interface Cliente {
    id: number;
    nome: string;
    telefone: string;
}

export type TipoMensagem = 'texto' | 'imagem' | 'audio' | 'video' | 'documento' | 'sticker';

export interface Mensagem {
    id: number;
    conversa_id: number;
    remetente: 'cliente' | 'bot' | 'humano';
    tipo: TipoMensagem;
    conteudo: string;
    evolution_message_id: string | null;
    enviada_em: string;
    delivery_status?: 'pending' | 'processing' | 'sent' | 'failed' | null;
}

export interface Conversa {
    id: number;
    cliente: Cliente | null;
    telefone_cliente: string;
    status_v2: 'ativa' | 'aguardando_humano' | 'em_atendimento_humano' | 'encerrada';
    ultima_mensagem_em: string | null;
    mensagens?: Mensagem[];
}

export interface ConversasPageProps extends PageProps {
    conversas: { data: Conversa[] };
    filtros: { status_v2?: string; busca?: string };
}

export interface SyncStatus {
    status: 'idle' | 'queued' | 'running' | 'completed' | 'failed' | 'cancelled';
    processed?: number;
    total?: number;
    imported?: number;
    ignored?: number;
    errors?: number;
    removed?: number;
    message?: string;
}
