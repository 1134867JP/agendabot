import { ServicoComboOpcao } from '@/Components/ServicosCombo';

// ─── Types ───────────────────────────────────────────────────────────────────

export interface AgendamentoCalendario {
    id: number;
    tipo: 'agendamento' | 'bloqueio' | 'intervalo';
    title: string;
    start: string;
    end: string;
    telefone: string;
    status: 'confirmado' | 'cancelado' | 'concluido' | 'bloqueado';
    /** Cliente não compareceu (o status fica "concluido"). */
    no_show?: boolean;
    valor_total: number | null;
    origem: 'whatsapp' | 'bot' | 'manual' | 'pagina_publica';
    profissional_id: number | null;
    profissional_nome: string | null;
    servico_nome: string | null;
    /** Ocorrência de um horário fixo (mensalista). */
    serie_id?: number | null;
}

export interface EntidadeAgenda {
    id: number;
    nome: string;
    tipo: 'recurso' | 'profissional';
    cor: string;
}

export interface ServicoAgenda extends ServicoComboOpcao {
    id: number;
    nome: string;
    duracao_minutos: number;
    valor_min: number | string | null;
    valor_max: number | string | null;
    profissional_ids: number[];
    recurso_ids: number[];
    requer_profissional: boolean;
    requer_recurso: boolean;
}

export interface ClienteBusca {
    id: number;
    nome: string;
    telefone: string;
    agendamentos_count: number;
}

export interface ColunaDia {
    id: number;
    nome: string;
    cor: string;
}

export interface Expediente {
    tipo: 'profissional' | 'recurso';
    id: number;
    dia_semana: number;
    inicio: string | null;
    fim: string | null;
    pausa_inicio: string | null;
    pausa_fim: string | null;
}

export interface HorarioLivre {
    inicio: number; // minutos do dia
    fim: number;
    entidadeId: number;
    entidadeNome: string;
}
