export interface EstabelecimentoPublico {
    nome: string;
    slug: string;
    cidade: string | null;
    endereco: string | null;
    rotulo_profissional: string;
    hoje?: { status: 'aberto' | 'abre' | 'fechado'; texto: string };
    /** Só dígitos, com 55; null quando o número não está conectado. */
    whatsapp?: string | null;
}

export interface ServicoPublico {
    id: number;
    nome: string;
    descricao: string | null;
    duracao_minutos: number;
    valor_min: number | null;
    valor_max: number | null;
}

export interface ProfissionalPublico {
    id: number;
    nome: string;
    servicos: { servico_id: number; valor: number | null; duracao_minutos: number }[];
}

export interface DiaDisponivel {
    data: string;
    semana: string;
    dia: string;
    mes: string;
    rotulo: string | null;
    horarios: string[];
}

export interface ReservaPublica {
    cliente_nome: string;
    servico: string | null;
    profissional: string | null;
    data: string;
    data_rotulo: string;
    hora: string;
    inicio_utc: string;
    fim_utc: string;
    duracao_minutos: number;
    valor_total: number | null;
    status: string;
    pode_cancelar: boolean;
    pode_remarcar: boolean;
}

const moeda = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });

export function formatarValor(valor: number | null | undefined): string | null {
    return valor === null || valor === undefined ? null : moeda.format(valor);
}

/** "R$ 40,00", "R$ 40,00 a R$ 60,00" ou "a partir de R$ 40,00". */
export function formatarFaixa(min: number | null, max: number | null): string | null {
    if (min === null) return null;
    if (max === null) return `a partir de ${moeda.format(min)}`;
    if (Math.abs(max - min) < 0.01) return moeda.format(min);
    return `${moeda.format(min)} a ${moeda.format(max)}`;
}

export function formatarDuracao(minutos: number): string {
    if (minutos < 60) return `${minutos} min`;
    const horas = Math.floor(minutos / 60);
    const resto = minutos % 60;
    return resto ? `${horas}h ${resto}min` : `${horas}h`;
}

/** Máscara do WhatsApp enquanto digita: (54) 99999-1234. */
export function mascararTelefone(valor: string): string {
    const d = valor.replace(/\D/g, '').replace(/^55(?=\d{10,11}$)/, '').slice(0, 11);
    if (d.length <= 2) return d.length ? `(${d}` : '';
    if (d.length <= 6) return `(${d.slice(0, 2)}) ${d.slice(2)}`;
    if (d.length <= 10) return `(${d.slice(0, 2)}) ${d.slice(2, 6)}-${d.slice(6)}`;
    return `(${d.slice(0, 2)}) ${d.slice(2, 7)}-${d.slice(7)}`;
}

/** Mensagem amigável a partir do erro do axios (409, 422, 429...). */
export function mensagemDeErro(erro: unknown, padrao = 'Não foi possível concluir agora. Tente de novo.'): string {
    const resposta = (erro as { response?: { status?: number; data?: { message?: string; errors?: Record<string, string[]> } } }).response;
    const errors = resposta?.data?.errors;
    if (errors) {
        const primeiro = Object.values(errors)[0];
        if (primeiro?.[0]) return primeiro[0];
    }
    if (resposta?.status === 404) return 'Não encontramos este agendamento ou o estabelecimento não está aceitando agendamentos online.';
    return resposta?.data?.message || padrao;
}
