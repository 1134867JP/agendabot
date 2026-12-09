import { createContext } from 'react';
import { corDaEquipe } from '@/lib/coresEquipe';
import { AgendamentoCalendario, EntidadeAgenda, Expediente, HorarioLivre, ServicoAgenda } from './tipos';

// ─── Constants ───────────────────────────────────────────────────────────────

export const PX_PER_HOUR = 64;

/** Faixa de horas visível no calendário (inicio inclusive, fim exclusive, 0–24). */
export interface Faixa { inicio: number; fim: number }
export const FAIXA_PADRAO: Faixa = { inicio: 7, fim: 21 };
export const FaixaContext = createContext<Faixa>(FAIXA_PADRAO);
export const alturaDaFaixa = (f: Faixa) => (f.fim - f.inicio) * PX_PER_HOUR;
export const horasDaFaixa = (f: Faixa) => Array.from({ length: f.fim - f.inicio + 1 }, (_, i) => i + f.inicio);

/** Minuto de término no dia; término à meia-noite (ou no dia seguinte) vira 24:00. */
export function minutoFim(a: AgendamentoCalendario): number {
    const ini = getMinutosSP(a.start);
    const fim = getMinutosSP(a.end);
    return fim <= ini ? 24 * 60 : fim;
}

/**
 * Onde a grade abre: hoje, um pouco antes da hora atual; em outro dia, um pouco
 * antes do primeiro horário marcado; sem nada marcado, no início do expediente.
 */
export function rolagemInicial(faixa: Faixa, eventos: AgendamentoCalendario[], contemHoje: boolean): number {
    let alvo = (faixa.inicio + 1) * 60;
    if (contemHoje) {
        alvo = getMinutosSP(new Date().toISOString()) - 60;
    } else if (eventos.length > 0) {
        alvo = Math.min(...eventos.map(e => getMinutosSP(e.start))) - 30;
    }
    return Math.max(0, (alvo - faixa.inicio * 60) * PX_PER_HOUR / 60);
}
export const ALL_PROFESSIONALS_ID = 0;

export const MONTHS = [
    'Janeiro','Fevereiro','Março','Abril','Maio','Junho',
    'Julho','Agosto','Setembro','Outubro','Novembro','Dezembro',
];

// ─── Helpers ─────────────────────────────────────────────────────────────────

export function addDays(d: Date, n: number) {
    const r = new Date(d); r.setDate(r.getDate() + n); return r;
}

export function startOfWeek(d: Date) {
    const r   = new Date(d);
    const day = r.getDay();
    r.setDate(r.getDate() - day + (day === 0 ? -6 : 1));
    r.setHours(0, 0, 0, 0);
    return r;
}

export function toISO(d: Date) {
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

export function fmtHora(iso: string) {
    return new Date(iso).toLocaleTimeString('pt-BR', {
        hour: '2-digit', minute: '2-digit', timeZone: 'America/Sao_Paulo',
    });
}

export function fmtDiaLongo(d: Date) {
    return d.toLocaleDateString('pt-BR', { weekday: 'long', day: '2-digit', month: 'long' });
}

export function getMinutosSP(iso: string): number {
    const d  = new Date(iso);
    const hh = parseInt(d.toLocaleString('en-US', { hour: '2-digit', hour12: false, timeZone: 'America/Sao_Paulo' }), 10);
    const mm = parseInt(d.toLocaleString('en-US', { minute: '2-digit', timeZone: 'America/Sao_Paulo' }), 10);
    return hh * 60 + mm;
}

export function getDateSP(iso: string): string {
    return new Date(iso).toLocaleDateString('sv-SE', { timeZone: 'America/Sao_Paulo' });
}

export function toLocalDateTimeInput(iso: string): string {
    const sp = new Date(iso).toLocaleString('sv-SE', { timeZone: 'America/Sao_Paulo' });
    return sp.slice(0, 16).replace(' ', 'T');
}

export function addMinutesToTime(time: string, minutes: number): string {
    const [hours, currentMinutes] = time.split(':').map(Number);
    const totalMinutes = (hours * 60 + currentMinutes + minutes) % (24 * 60);

    return `${String(Math.floor(totalMinutes / 60)).padStart(2, '0')}:${String(totalMinutes % 60).padStart(2, '0')}`;
}

export function normalizePhone(phone: string): string {
    return phone.replace(/\D/g, '').slice(0, 13);
}

export function isValidPhone(phone: string): boolean {
    return /^(?:55)?[1-9][0-9]{9,10}$/.test(normalizePhone(phone));
}

export const professionalColor = corDaEquipe;

export function descricaoServico(servico: ServicoAgenda, profissionalId?: number) {
    // Preço e duração próprios do profissional, quando cadastrados.
    const proprio = profissionalId ? servico.personalizado_por_profissional?.[String(profissionalId)] : undefined;
    const partes = [`${proprio?.duracao_minutos || servico.duracao_minutos} min`];
    const minimo = proprio?.valor ?? (servico.valor_min != null ? Number(servico.valor_min) : null);
    const maximo = proprio?.valor ?? (servico.valor_max != null ? Number(servico.valor_max) : null);

    if (minimo != null && maximo != null && Math.abs(minimo - maximo) < 0.01) {
        partes.push(minimo.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' }));
    } else if (minimo != null) {
        partes.push(`a partir de ${minimo.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })}`);
    }

    return partes.join(' · ');
}

// ─── Color ───────────────────────────────────────────────────────────────────

export function slotColor(a: AgendamentoCalendario): { accent: string; bg: string; text: string } {
    if (a.tipo === 'bloqueio')   return { accent: 'var(--tone-slate)', bg: 'rgba(100,116,139,0.16)', text: 'var(--tone-slate-fg)' };
    if (a.tipo === 'intervalo')  return { accent: 'var(--tone-sand)', bg: 'rgba(217,165,91,0.10)',  text: 'var(--tone-sand-fg)' };
    if (a.status === 'cancelado') return { accent: 'var(--danger-text)', bg: 'rgba(239,68,68,0.07)',   text: 'var(--danger-text)' };
    if (a.status === 'concluido') return { accent: '#6b7280', bg: 'rgba(107,114,128,0.07)', text: 'var(--text-3)' };
    if (a.profissional_id)        return professionalColor(a.profissional_id);
    if (a.origem === 'manual')    return { accent: 'var(--tone-blue)', bg: 'rgba(59,130,246,0.08)',  text: 'var(--tone-blue-fg)' };
    return                               { accent: 'var(--tone-green)', bg: 'rgba(52,211,153,0.08)',  text: 'var(--tone-green-fg)' };
}

// ─── Event Block (desktop proportional) ──────────────────────────────────────

export function eventPosition(a: AgendamentoCalendario, faixa: Faixa): { top: number; height: number } {
    const base     = faixa.inicio * 60;
    const startMin = Math.max(getMinutosSP(a.start), base);
    const endMin   = Math.min(minutoFim(a), faixa.fim * 60);
    const top      = (startMin - base) * PX_PER_HOUR / 60;
    const height   = Math.max(16, (endMin - startMin) * PX_PER_HOUR / 60);
    return { top, height };
}

export function eventLane(event: AgendamentoCalendario, dayEvents: AgendamentoCalendario[]): { index: number; count: number } {
    const eventStart = new Date(event.start).getTime();
    const eventEnd = new Date(event.end).getTime();
    const simultaneous = dayEvents
        .filter(other => {
            const otherStart = new Date(other.start).getTime();
            const otherEnd = new Date(other.end).getTime();
            return eventStart < otherEnd && eventEnd > otherStart;
        })
        .sort((a, b) => (a.profissional_id ?? 0) - (b.profissional_id ?? 0) || a.id - b.id);

    return {
        index: Math.max(0, simultaneous.findIndex(item => item.id === event.id)),
        count: Math.max(1, simultaneous.length),
    };
}

export const paraMinutos = (h: string | null): number | null => {
    if (!h) return null;
    const [hh, mm] = h.split(':').map(Number);
    return Number.isFinite(hh) && Number.isFinite(mm) ? hh * 60 + mm : null;
};

export const paraHora = (min: number) => `${String(Math.floor(min / 60)).padStart(2, '0')}:${String(min % 60).padStart(2, '0')}`;

/** Tira de [ini, fim] os trechos ocupados; devolve o que sobra, em ordem. */
export function subtrair(faixas: [number, number][], ocupados: [number, number][]): [number, number][] {
    let resto = faixas;
    for (const [oi, of] of ocupados) {
        resto = resto.flatMap(([i, f]) => {
            if (of <= i || oi >= f) return [[i, f] as [number, number]];
            const partes: [number, number][] = [];
            if (oi > i) partes.push([i, oi]);
            if (of < f) partes.push([of, f]);
            return partes;
        });
    }
    return resto;
}

/**
 * Horários livres do dia: expediente de cada profissional/espaço menos pausa,
 * agendamentos e bloqueios. Hoje, só a partir de agora. Só mostra vagas em que
 * caiba o serviço mais curto.
 */
export function horariosLivres(
    dia: Date,
    entidades: EntidadeAgenda[],
    expediente: Expediente[],
    eventos: AgendamentoCalendario[],
    duracaoMinima: number,
): HorarioLivre[] {
    const iso = toISO(dia);
    const doDia = eventos.filter(e => getDateSP(e.start) === iso && e.status !== 'cancelado');
    const hojeIso = getDateSP(new Date().toISOString());
    if (iso < hojeIso) return [];
    const agora = iso === hojeIso ? Math.ceil(getMinutosSP(new Date().toISOString()) / 15) * 15 : 0;

    return entidades.flatMap(ent => {
        const turnos = expediente.filter(x => x.tipo === ent.tipo && x.id === ent.id && x.dia_semana === dia.getDay());
        const faixas = turnos.flatMap(t => {
            const ini = paraMinutos(t.inicio);
            let fim = paraMinutos(t.fim);
            if (ini === null || fim === null) return [];
            if (fim <= ini) fim = 24 * 60;
            const pi = paraMinutos(t.pausa_inicio);
            const pf = paraMinutos(t.pausa_fim);
            return pi !== null && pf !== null && pf > pi ? subtrair([[ini, fim]], [[pi, pf]]) : [[ini, fim] as [number, number]];
        });
        const ocupados = doDia
            .filter(e => ent.tipo === 'recurso' || e.profissional_id === ent.id || (e.tipo === 'bloqueio' && e.profissional_id === null))
            .map(e => [getMinutosSP(e.start), minutoFim(e)] as [number, number]);
        const comAgora: [number, number][] = agora > 0 ? [[0, agora], ...ocupados] : ocupados;

        return subtrair(faixas, comAgora)
            .filter(([i, f]) => f - i >= duracaoMinima)
            .map(([i, f]) => ({ inicio: i, fim: f, entidadeId: ent.id, entidadeNome: ent.nome }));
    }).sort((x, y) => x.inicio - y.inicio || x.entidadeNome.localeCompare(y.entidadeNome));
}
