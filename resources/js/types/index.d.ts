export interface User {
    id: number;
    name: string;
    email: string;
    email_verified_at?: string;
    is_super_admin: boolean;
}

export type TipoServico = 'barbeiro' | 'quadra' | 'estetica' | 'clinica' | 'studio' | 'personalizado';
export type StatusWhatsApp = 'open' | 'close' | 'desconhecido';
export type StatusAgendamento = 'confirmado' | 'agendado' | 'cancelado' | 'concluido';

export type SubscriptionStatus = 'trial' | 'active' | 'past_due' | 'blocked' | 'canceled';

export interface Tenant {
    id: number;
    nome: string;
    slug: string;
    tipo_servico: TipoServico;
    tipo_servico_personalizado?: string | null;
    whatsapp_conectado: boolean;
    telefone_whatsapp?: string | null;
    evolution_instance: string | null;
    ativo: boolean;
    subscription_status: SubscriptionStatus;
    trial_ends_at: string | null;
    subscription_ends_at: string | null;
    plano: 'starter' | 'pro' | 'business';
    // Bot & IA fields
    nome_agente?: string | null;
    tom_voz?: 'formal' | 'semiformal' | 'descontraido' | null;
    instrucoes_extras?: string | null;
    bot_saudacao?: string | null;
    bot_ativo?: boolean | null;
    ramo_negocio?: string | null;
    descricao_negocio?: string | null;
    cidade?: string | null;
    timezone?: string | null;
    endereco?: string | null;
    horarios_funcionamento?: string | null;
    horarios_funcionamento_semana?: HorarioFuncionamentoDia[] | null;
    modo_bot?: 'agendamento' | 'triagem' | null;
    horario_atendimento?: HorarioAtendimentoDia[] | null;
    mensagem_fora_horario?: string | null;
    lembrete_ativo?: boolean | null;
    lembrete_texto?: string | null;
    lembrete_horas_antes?: number;
    reengajamento_ativo?: boolean;
    reengajamento_dias?: number;
    reengajamento_texto?: string | null;
    whatsapp_provider?: 'evolution' | 'meta_cloud' | null;
    avaliacao_ativa?: boolean;
    avaliacao_link_google?: string | null;
    asaas_wallet_id?: string | null;
    agenda?: {
        modo: 'profissional' | 'recurso' | 'combinada';
        profissional: string;
        profissionais: string;
        recurso: string;
        recursos: string;
    };
}

export interface HorarioAtendimentoDia {
    ativo: boolean;
    abertura: string;
    fechamento: string;
}

export interface PeriodoFuncionamento {
    abertura: string;
    fechamento: string;
}

export interface HorarioFuncionamentoDia {
    ativo: boolean;
    periodos: PeriodoFuncionamento[];
}

export interface SubscriptionInfo {
    status: SubscriptionStatus;
    trial_ends_at: string | null;
    subscription_ends_at: string | null;
    plano: string;
    isento_cobranca: boolean;
}

/** Plano como o backend envia (App\Support\PlanoCatalogo::publico, fonte config/plans.php). */
export interface PlanoPublico {
    nome: string;
    descricao: string;
    destaque: boolean;
    valor: number;
    valor_anual: number;
    economia_anual: number;
    taxa_agendamento_bot: number;
    profissionais: number | null;
    limite_bot_mes: number | null;
    features: string[];
    nao_inclui: string[];
}

export interface HorarioFuncionamento {
    id: number;
    dia_semana: number;
    abertura: string;
    fechamento: string;
}

export interface Recurso {
    id: number;
    nome: string;
    descricao: string | null;
    valor_hora: number;
    duracao_padrao_minutos: number;
    ativo: boolean;
    horarios_funcionamento: HorarioFuncionamento[];
}

export interface Agendamento {
    id: number;
    recurso: Recurso | null;
    profissional?: { id: number; nome: string } | null;
    servico?: { id: number; nome: string; duracao_minutos?: number | null } | null;
    /** "Corte + Barba" quando o atendimento tem mais de um serviço. */
    servicos_nome?: string | null;
    deposit_status?: 'pending' | 'paid' | null;
    deposit_amount?: string | number | null;
    deposit_payment_url?: string | null;
    cliente_nome: string;
    cliente_telefone: string;
    inicio: string;
    fim: string;
    data_hora?: string | null;
    duracao_minutos?: number | null;
    status: StatusAgendamento;
    /** Cliente não compareceu (o status fica "concluido"). */
    no_show?: boolean;
    valor_total: number | null;
    origem: 'bot' | 'whatsapp' | 'manual' | 'pagina_publica';
    observacoes: string | null;
    /** Ocorrência de um horário fixo (mensalista). */
    serie_id?: number | null;
}

export interface PaginatedData<T> {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    links: { url: string | null; label: string; active: boolean }[];
}

export type PageProps<
    T extends Record<string, unknown> = Record<string, unknown>,
> = T & {
    auth: {
        user: User;
    };
    subscription?: SubscriptionInfo | null;
};
