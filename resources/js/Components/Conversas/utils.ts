import { Conversa } from './tipos';

export const STATUS_LABEL: Record<string, string> = {
    ativa:                 'Ativa',
    aguardando_humano:     'Aguardando equipe',
    em_atendimento_humano: 'Em atendimento',
    encerrada:             'Encerrada',
};

export const STATUS_DOT: Record<string, string> = {
    ativa:                 'var(--tone-green)',
    aguardando_humano:     'var(--tone-amber-fg)',
    em_atendimento_humano: 'var(--tone-indigo-fg)',
    encerrada:             'var(--text-3)',
};

export function dataDaApi(valor: string): Date {
    const normalizado = valor.includes('T') ? valor : valor.replace(' ', 'T');
    const temFuso = /(?:Z|[+-]\d{2}:?\d{2})$/.test(normalizado);

    // Alguns registros chegam como UTC sem o sufixo Z. Sem ele, o navegador
    // interpreta 01:19 como hora local e exibe três horas adiantado no Brasil.
    return new Date(temFuso ? normalizado : `${normalizado}Z`);
}

export function fmtHora(iso: string) {
    return dataDaApi(iso).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
}

export function chaveDia(iso: string): string {
    const d = dataDaApi(iso);
    return `${d.getFullYear()}-${d.getMonth()}-${d.getDate()}`;
}

export function fmtDia(iso: string): string {
    const d = dataDaApi(iso);
    const inicio = (x: Date) => new Date(x.getFullYear(), x.getMonth(), x.getDate()).getTime();
    const dias = Math.round((inicio(new Date()) - inicio(d)) / 86400000);
    if (dias === 0) return 'Hoje';
    if (dias === 1) return 'Ontem';
    if (dias > 1 && dias < 7) {
        const semana = d.toLocaleDateString('pt-BR', { weekday: 'long' });
        return semana.charAt(0).toUpperCase() + semana.slice(1);
    }
    return d.toLocaleDateString('pt-BR', { day: '2-digit', month: 'short', year: dias > 300 ? 'numeric' : undefined }).replace('.', '');
}

export function fmtRelativo(iso: string | null) {
    if (!iso) return '';
    const d = dataDaApi(iso);
    const agora = new Date();
    const diffMin = Math.floor((agora.getTime() - d.getTime()) / 60000);
    if (diffMin < 1)  return 'agora';
    if (diffMin < 60) return `${diffMin}m`;
    const diffH = Math.floor(diffMin / 60);
    if (diffH < 24)   return `${diffH}h`;
    return d.toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' });
}

export function nomeRealDe(c: Conversa): string | null {
    const nome = c.cliente?.nome?.trim();
    if (!nome) return null;

    const normalizado = nome.toLowerCase();
    const placeholders = ['', 'você', 'you', 'cliente whatsapp'];
    const pareceTelefone = /^\+?[\d\s().-]+$/.test(nome);

    return pareceTelefone || placeholders.includes(normalizado) ? null : nome;
}

export function formatarTelefone(telefone: string): string {
    const n = telefone.replace(/\D/g, '');
    const br = n.startsWith('55') ? n.slice(2) : n;

    if (br.length === 11) return `+55 (${br.slice(0, 2)}) ${br.slice(2, 7)}-${br.slice(7)}`;
    if (br.length === 10) return `+55 (${br.slice(0, 2)}) ${br.slice(2, 6)}-${br.slice(6)}`;

    return telefone;
}

export function nomeDe(c: Conversa): string {
    return nomeRealDe(c) ?? formatarTelefone(c.telefone_cliente);
}
