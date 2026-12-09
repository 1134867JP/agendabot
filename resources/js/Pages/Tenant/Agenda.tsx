import { Head, Link, router } from '@inertiajs/react';
import ServicosCombo, { ServicoComboOpcao, resumoServicos } from '@/Components/ServicosCombo';
import { createContext, useState, useEffect, useCallback, useContext, useMemo, useRef } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import AgendaViewTabs from '@/Components/AgendaViewTabs';
import RepeticaoCampos, { Repeticao } from '@/Components/Agenda/RepeticaoCampos';
import Modal from '@/Components/Modal';
import StatusBadge from '@/Components/UI/StatusBadge';
import { PageProps, Recurso, Tenant } from '@/types';
import { rotuloOrigem } from '@/lib/origem';
import { corDaEquipe } from '@/lib/coresEquipe';
import { iniciais } from '@/lib/iniciais';

// ─── Types ───────────────────────────────────────────────────────────────────

interface AgendamentoCalendario {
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

interface EntidadeAgenda {
    id: number;
    nome: string;
    tipo: 'recurso' | 'profissional';
    cor: string;
}

interface Props extends PageProps {
    tenant: Tenant;
    agenda: { profissional: string; profissionais: string; recurso: string; recursos: string; modo: 'profissional' | 'recurso' | 'combinada' };
    recursos: Recurso[];
    profissionais: { id: number; nome: string }[];
    servicos: ServicoAgenda[];
    /** Horas mostradas no calendário (abertura/fechamento do estabelecimento com folga). */
    faixa_horaria?: Faixa;
    expediente?: Expediente[];
}

interface ServicoAgenda extends ServicoComboOpcao {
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

interface ClienteBusca {
    id: number;
    nome: string;
    telefone: string;
    agendamentos_count: number;
}

// ─── Constants ───────────────────────────────────────────────────────────────

const PX_PER_HOUR = 64;

/** Faixa de horas visível no calendário (inicio inclusive, fim exclusive, 0–24). */
interface Faixa { inicio: number; fim: number }
const FAIXA_PADRAO: Faixa = { inicio: 7, fim: 21 };
const FaixaContext = createContext<Faixa>(FAIXA_PADRAO);
const alturaDaFaixa = (f: Faixa) => (f.fim - f.inicio) * PX_PER_HOUR;
const horasDaFaixa = (f: Faixa) => Array.from({ length: f.fim - f.inicio + 1 }, (_, i) => i + f.inicio);

/** Minuto de término no dia; término à meia-noite (ou no dia seguinte) vira 24:00. */
function minutoFim(a: AgendamentoCalendario): number {
    const ini = getMinutosSP(a.start);
    const fim = getMinutosSP(a.end);
    return fim <= ini ? 24 * 60 : fim;
}

/**
 * Onde a grade abre: hoje, um pouco antes da hora atual; em outro dia, um pouco
 * antes do primeiro horário marcado; sem nada marcado, no início do expediente.
 */
function rolagemInicial(faixa: Faixa, eventos: AgendamentoCalendario[], contemHoje: boolean): number {
    let alvo = (faixa.inicio + 1) * 60;
    if (contemHoje) {
        alvo = getMinutosSP(new Date().toISOString()) - 60;
    } else if (eventos.length > 0) {
        alvo = Math.min(...eventos.map(e => getMinutosSP(e.start))) - 30;
    }
    return Math.max(0, (alvo - faixa.inicio * 60) * PX_PER_HOUR / 60);
}
const ALL_PROFESSIONALS_ID = 0;

const MONTHS = [
    'Janeiro','Fevereiro','Março','Abril','Maio','Junho',
    'Julho','Agosto','Setembro','Outubro','Novembro','Dezembro',
];

// ─── Helpers ─────────────────────────────────────────────────────────────────

function addDays(d: Date, n: number) {
    const r = new Date(d); r.setDate(r.getDate() + n); return r;
}

function startOfWeek(d: Date) {
    const r   = new Date(d);
    const day = r.getDay();
    r.setDate(r.getDate() - day + (day === 0 ? -6 : 1));
    r.setHours(0, 0, 0, 0);
    return r;
}

function toISO(d: Date) {
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

function fmtHora(iso: string) {
    return new Date(iso).toLocaleTimeString('pt-BR', {
        hour: '2-digit', minute: '2-digit', timeZone: 'America/Sao_Paulo',
    });
}

function fmtDiaLongo(d: Date) {
    return d.toLocaleDateString('pt-BR', { weekday: 'long', day: '2-digit', month: 'long' });
}

function getMinutosSP(iso: string): number {
    const d  = new Date(iso);
    const hh = parseInt(d.toLocaleString('en-US', { hour: '2-digit', hour12: false, timeZone: 'America/Sao_Paulo' }), 10);
    const mm = parseInt(d.toLocaleString('en-US', { minute: '2-digit', timeZone: 'America/Sao_Paulo' }), 10);
    return hh * 60 + mm;
}

function getDateSP(iso: string): string {
    return new Date(iso).toLocaleDateString('sv-SE', { timeZone: 'America/Sao_Paulo' });
}

function toLocalDateTimeInput(iso: string): string {
    const sp = new Date(iso).toLocaleString('sv-SE', { timeZone: 'America/Sao_Paulo' });
    return sp.slice(0, 16).replace(' ', 'T');
}

function addMinutesToTime(time: string, minutes: number): string {
    const [hours, currentMinutes] = time.split(':').map(Number);
    const totalMinutes = (hours * 60 + currentMinutes + minutes) % (24 * 60);

    return `${String(Math.floor(totalMinutes / 60)).padStart(2, '0')}:${String(totalMinutes % 60).padStart(2, '0')}`;
}

function normalizePhone(phone: string): string {
    return phone.replace(/\D/g, '').slice(0, 13);
}

function isValidPhone(phone: string): boolean {
    return /^(?:55)?[1-9][0-9]{9,10}$/.test(normalizePhone(phone));
}

const professionalColor = corDaEquipe;

function descricaoServico(servico: ServicoAgenda, profissionalId?: number) {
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

function slotColor(a: AgendamentoCalendario): { accent: string; bg: string; text: string } {
    if (a.tipo === 'bloqueio')   return { accent: 'var(--tone-slate)', bg: 'rgba(100,116,139,0.16)', text: 'var(--tone-slate-fg)' };
    if (a.tipo === 'intervalo')  return { accent: 'var(--tone-sand)', bg: 'rgba(217,165,91,0.10)',  text: 'var(--tone-sand-fg)' };
    if (a.status === 'cancelado') return { accent: 'var(--danger-text)', bg: 'rgba(239,68,68,0.07)',   text: 'var(--danger-text)' };
    if (a.status === 'concluido') return { accent: '#6b7280', bg: 'rgba(107,114,128,0.07)', text: 'var(--text-3)' };
    if (a.profissional_id)        return professionalColor(a.profissional_id);
    if (a.origem === 'manual')    return { accent: 'var(--tone-blue)', bg: 'rgba(59,130,246,0.08)',  text: 'var(--tone-blue-fg)' };
    return                               { accent: 'var(--tone-green)', bg: 'rgba(52,211,153,0.08)',  text: 'var(--tone-green-fg)' };
}

// ─── Mini Calendar ────────────────────────────────────────────────────────────

function MiniCalendar({
    selected,
    onSelect,
    dotDates,
}: {
    selected: Date;
    onSelect: (d: Date) => void;
    dotDates: Set<string>;
}) {
    const [vm, setVm] = useState(() => new Date(selected.getFullYear(), selected.getMonth(), 1));

    useEffect(() => {
        setVm(new Date(selected.getFullYear(), selected.getMonth(), 1));
    // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [selected.getFullYear(), selected.getMonth()]);

    const hoje  = toISO(new Date());
    const selISO = toISO(selected);
    const year   = vm.getFullYear();
    const month  = vm.getMonth();

    const firstDow   = (new Date(year, month, 1).getDay() + 6) % 7; // Mon = 0
    const daysInMonth = new Date(year, month + 1, 0).getDate();

    const cells: (Date | null)[] = [];
    for (let i = 0; i < firstDow; i++) cells.push(null);
    for (let d = 1; d <= daysInMonth; d++) cells.push(new Date(year, month, d));
    while (cells.length % 7 !== 0) cells.push(null);

    const prev = () => setVm(month === 0 ? new Date(year - 1, 11, 1) : new Date(year, month - 1, 1));
    const next = () => setVm(month === 11 ? new Date(year + 1, 0, 1) : new Date(year, month + 1, 1));

    return (
        <div className="select-none px-3 pt-4 pb-3">
            {/* Month header */}
            <div className="mb-3 flex items-center justify-between">
                <button
                    type="button"
                    onClick={prev}
                    aria-label="Mês anterior"
                    className="flex h-10 w-10 items-center justify-center rounded-lg transition-colors hover:bg-(--bg-surface-2)"
                    style={{ color: 'var(--text-3)' }}
                >
                    <svg width={11} height={11} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round">
                        <path d="M15 18l-6-6 6-6"/>
                    </svg>
                </button>
                <span className="text-[12px] font-semibold" style={{ color: 'var(--text-1)' }}>
                    {MONTHS[month]} {year}
                </span>
                <button
                    type="button"
                    onClick={next}
                    aria-label="Próximo mês"
                    className="flex h-10 w-10 items-center justify-center rounded-lg transition-colors hover:bg-(--bg-surface-2)"
                    style={{ color: 'var(--text-3)' }}
                >
                    <svg width={11} height={11} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round">
                        <path d="M9 18l6-6-6-6"/>
                    </svg>
                </button>
            </div>

            {/* Weekday labels */}
            <div className="mb-1 grid grid-cols-7 text-center">
                {['S','T','Q','Q','S','S','D'].map((d, i) => (
                    <span key={i} style={{ fontSize: 10, color: 'var(--text-3)', fontWeight: 600 }}>{d}</span>
                ))}
            </div>

            {/* Day cells */}
            <div className="grid grid-cols-7">
                {cells.map((d, i) => {
                    if (!d) return <div key={i} style={{ height: 36 }} />;
                    const iso    = toISO(d);
                    const isSel  = iso === selISO;
                    const isToday = iso === hoje;
                    const hasDot = dotDates.has(iso);
                    return (
                        <button
                            key={i}
                            onClick={() => onSelect(d)}
                            className="relative flex flex-col items-center justify-center rounded-full transition-colors"
                            style={{
                                height: 36,
                                fontSize: 12,
                                fontWeight: isSel || isToday ? 600 : 400,
                                background: isSel ? 'var(--jade)' : 'transparent',
                                color: isSel ? 'var(--accent-contrast)' : isToday ? 'var(--jade)' : 'var(--text-2)',
                            }}
                        >
                            {d.getDate()}
                            {hasDot && !isSel && (
                                <span
                                    className="absolute block rounded-full"
                                    style={{ bottom: 2, width: 4, height: 4, background: isToday ? 'var(--jade)' : 'var(--text-3)' }}
                                />
                            )}
                        </button>
                    );
                })}
            </div>
        </div>
    );
}

// ─── Now Indicator ────────────────────────────────────────────────────────────

function NowIndicator() {
    const faixa = useContext(FaixaContext);
    const [top, setTop] = useState<number | null>(null);

    useEffect(() => {
        const calc = () => {
            const min  = getMinutosSP(new Date().toISOString());
            const base = faixa.inicio * 60;
            const end  = faixa.fim * 60;
            if (min < base || min > end) { setTop(null); return; }
            setTop((min - base) * PX_PER_HOUR / 60);
        };
        calc();
        const id = setInterval(calc, 30_000);
        return () => clearInterval(id);
    }, [faixa.inicio, faixa.fim]);

    if (top === null) return null;

    return (
        <div
            className="pointer-events-none absolute left-0 right-0 z-10 flex items-center"
            style={{ top }}
        >
            <div
                className="h-2 w-2 shrink-0 rounded-full"
                style={{ background: 'var(--accent)', marginLeft: -4 }}
            />
            <div className="flex-1" style={{ borderTop: '1.5px solid var(--accent)', opacity: 0.7 }} />
        </div>
    );
}

// ─── Event Block (desktop proportional) ──────────────────────────────────────

function eventPosition(a: AgendamentoCalendario, faixa: Faixa): { top: number; height: number } {
    const base     = faixa.inicio * 60;
    const startMin = Math.max(getMinutosSP(a.start), base);
    const endMin   = Math.min(minutoFim(a), faixa.fim * 60);
    const top      = (startMin - base) * PX_PER_HOUR / 60;
    const height   = Math.max(16, (endMin - startMin) * PX_PER_HOUR / 60);
    return { top, height };
}

function eventLane(event: AgendamentoCalendario, dayEvents: AgendamentoCalendario[]): { index: number; count: number } {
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

function EventBlock({
    event,
    dayEvents,
    onClick,
}: {
    event: AgendamentoCalendario;
    dayEvents: AgendamentoCalendario[];
    onClick: (a: AgendamentoCalendario) => void;
}) {
    const faixa = useContext(FaixaContext);
    const { top, height }      = eventPosition(event, faixa);
    const lane = eventLane(event, dayEvents);
    const { accent, bg, text } = slotColor(event);
    const compact = height < 40;
    // Com horários simultâneos a coluna fica estreita: o primeiro nome e a hora
    // dizem mais que um nome inteiro cortado ("Rafae…").
    const estreito = lane.count > 1;
    const nome = estreito ? event.title.trim().split(/\s+/)[0] : event.title;
    const horario = `${fmtHora(event.start)}–${fmtHora(event.end)}`;
    const resumo = [event.title, horario, event.profissional_nome].filter(Boolean).join(' · ');

    return (
        <button
            type="button"
            onClick={e => { e.stopPropagation(); onClick(event); }}
            title={resumo}
            aria-label={resumo}
            className="absolute cursor-pointer overflow-hidden rounded-md text-left transition-all hover:z-20 hover:brightness-110 focus-visible:z-20 focus-visible:outline-2 focus-visible:outline-offset-1"
            style={{
                top,
                height,
                left: `calc(${lane.index * 100 / lane.count}% + 3px)`,
                width: `calc(${100 / lane.count}% - 6px)`,
                background: bg,
                borderLeft: `3px solid ${accent}`,
                outlineColor: accent,
                zIndex: 1,
            }}
        >
            <div className="px-1.5 py-1" style={{ color: text }}>
                {compact ? (
                    <p className="truncate text-[10px] font-semibold leading-tight">
                        <span className="opacity-75">{fmtHora(event.start)}</span> {nome}
                    </p>
                ) : (
                    <>
                        <p className="truncate text-[11px] font-semibold leading-tight">{nome}</p>
                        <div className="mt-0.5 flex items-center gap-1 text-[10px] leading-tight opacity-75">
                            {event.profissional_id && !estreito && (
                                <span className="h-1.5 w-1.5 shrink-0 rounded-full" style={{ background: professionalColor(event.profissional_id).accent }} />
                            )}
                            <span className="truncate">
                                {estreito
                                    ? fmtHora(event.start)
                                    : `${event.profissional_nome ? `${event.profissional_nome} · ` : ''}${horario}`}
                            </span>
                        </div>
                    </>
                )}
            </div>
        </button>
    );
}

// ─── Week Grid (desktop) ──────────────────────────────────────────────────────

function WeekGrid({
    dias,
    agendamentos,
    loading,
    onSlotClick,
    onDetalhe,
}: {
    dias: Date[];
    agendamentos: AgendamentoCalendario[];
    loading: boolean;
    onSlotClick: (data: string, hora: string) => void;
    onDetalhe: (a: AgendamentoCalendario) => void;
}) {
    const hoje   = toISO(new Date());
    const bodyRef = useRef<HTMLDivElement>(null);
    const faixa = useContext(FaixaContext);
    const HOURS = horasDaFaixa(faixa);
    const TOTAL_HEIGHT = alturaDaFaixa(faixa);
    const isosDaSemana = dias.map(toISO);
    const eventosDaSemana = agendamentos.filter(a => isosDaSemana.includes(getDateSP(a.start)));
    const primeiroEvento = eventosDaSemana.reduce<string>((m, a) => (m === '' || a.start < m ? a.start : m), '');

    // Abre perto da hora atual (semana de hoje) ou do primeiro horário marcado.
    useEffect(() => {
        if (bodyRef.current) {
            bodyRef.current.scrollTop = rolagemInicial(faixa, eventosDaSemana, isosDaSemana.includes(hoje));
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [isosDaSemana[0], primeiroEvento, faixa.inicio]);

    return (
        <div className="flex min-h-0 flex-1 flex-col">
            {/* Sticky day headers */}
            <div
                className="flex shrink-0"
                style={{ borderBottom: '1px solid var(--border)', background: 'var(--glass-bg)' }}
            >
                <div style={{ width: 52, flexShrink: 0 }} />
                {dias.map((d, i) => {
                    const isHoje = toISO(d) === hoje;
                    return (
                        <div
                            key={i}
                            className="flex-1 py-2 text-center"
                            style={{ borderLeft: '1px solid var(--border)' }}
                        >
                            <p
                                className="text-xs font-semibold"
                                style={{ color: isHoje ? 'var(--jade)' : 'var(--text-3)' }}
                            >
                                {d.toLocaleDateString('pt-BR', { weekday: 'short' })}
                            </p>
                            <div
                                className="mx-auto mt-1 flex h-7 w-7 items-center justify-center rounded-full text-[13px] font-semibold"
                                style={{
                                    background: isHoje ? 'var(--jade)' : 'transparent',
                                    color: isHoje ? 'var(--accent-contrast)' : 'var(--text-1)',
                                }}
                            >
                                {d.getDate()}
                            </div>
                        </div>
                    );
                })}
            </div>

            {/* Scrollable body */}
            <div ref={bodyRef} className="flex-1 overflow-y-auto overscroll-contain">
                {loading ? (
                    <div className="flex items-center justify-center" style={{ height: TOTAL_HEIGHT }}>
                        <svg className="h-5 w-5 animate-spin" fill="none" viewBox="0 0 24 24" style={{ color: 'var(--text-3)' }}>
                            <circle className="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" strokeWidth="4" />
                            <path className="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" />
                        </svg>
                    </div>
                ) : (
                    <div className="flex" style={{ height: TOTAL_HEIGHT }}>
                        {/* Time gutter */}
                        <div style={{ width: 52, flexShrink: 0, position: 'relative' }}>
                            {HOURS.slice(0, -1).map(h => (
                                <div
                                    key={h}
                                    className="absolute right-2 font-mono"
                                    style={{
                                        top: Math.max(2, (h - faixa.inicio) * PX_PER_HOUR - 7),
                                        fontSize: 10,
                                        color: 'var(--text-3)',
                                    }}
                                >
                                    {String(h).padStart(2, '0')}:00
                                </div>
                            ))}
                        </div>

                        {/* Day columns */}
                        {dias.map((d, dIdx) => {
                            const iso       = toISO(d);
                            const isHoje    = iso === hoje;
                            const dayEvents = agendamentos.filter(a => getDateSP(a.start) === iso);
                            return (
                                <div
                                    key={dIdx}
                                    style={{
                                        flex: 1,
                                        position: 'relative',
                                        borderLeft: '1px solid var(--border)',
                                        background: isHoje ? 'rgba(0,168,132,0.02)' : undefined,
                                    }}
                                >
                                    {/* Hour slot lines & click areas */}
                                    {HOURS.slice(0, -1).map(h => (
                                        <div
                                            key={h}
                                            onClick={() => onSlotClick(iso, `${String(h).padStart(2, '0')}:00`)}
                                            className="absolute left-0 right-0 cursor-pointer transition-colors hover:bg-(--accent-light)"
                                            style={{
                                                top: (h - faixa.inicio) * PX_PER_HOUR,
                                                height: PX_PER_HOUR,
                                                borderTop: '1px solid var(--border)',
                                            }}
                                        />
                                    ))}

                                    {/* Events */}
                                    {dayEvents.map(a => (
                                        <EventBlock key={`${a.tipo}-${a.id}`} event={a} dayEvents={dayEvents} onClick={onDetalhe} />
                                    ))}

                                    {/* Current time indicator */}
                                    {isHoje && <NowIndicator />}
                                </div>
                            );
                        })}
                    </div>
                )}
            </div>
        </div>
    );
}

// ─── Day by professional (desktop) ────────────────────────────────────────────

interface ColunaDia {
    id: number;
    nome: string;
    cor: string;
}

function DayByProfessionalGrid({
    dia,
    colunas,
    agendamentos,
    filtrarPorProfissional,
    onSlotClick,
    onDetalhe,
}: {
    dia: Date;
    colunas: ColunaDia[];
    agendamentos: AgendamentoCalendario[];
    /** Em agendas por profissional cada coluna mostra só os eventos daquela pessoa. */
    filtrarPorProfissional: boolean;
    onSlotClick: (data: string, hora: string, colunaId: number) => void;
    onDetalhe: (a: AgendamentoCalendario) => void;
}) {
    const iso = toISO(dia);
    const isHoje = iso === toISO(new Date());
    const bodyRef = useRef<HTMLDivElement>(null);
    const eventosDoDia = agendamentos.filter(a => getDateSP(a.start) === iso);
    const faixa = useContext(FaixaContext);
    const HOURS = horasDaFaixa(faixa);
    const TOTAL_HEIGHT = alturaDaFaixa(faixa);
    const primeiroEvento = eventosDoDia.reduce<string>((m, a) => (m === '' || a.start < m ? a.start : m), '');

    // Abre perto da hora atual (hoje) ou do primeiro horário marcado no dia.
    useEffect(() => {
        if (bodyRef.current) bodyRef.current.scrollTop = rolagemInicial(faixa, eventosDoDia, isHoje);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [iso, primeiroEvento, faixa.inicio]);

    return (
        <div className="flex min-h-0 flex-1 flex-col">
            <div className="flex shrink-0" style={{ borderBottom: '1px solid var(--border)', background: 'var(--glass-bg)' }}>
                <div style={{ width: 52, flexShrink: 0 }} />
                {colunas.map(coluna => {
                    const total = eventosDoDia.filter(a => a.tipo === 'agendamento' && a.status !== 'cancelado'
                        && (!filtrarPorProfissional || a.profissional_id === coluna.id)).length;
                    return (
                        <div key={coluna.id} className="flex flex-1 items-center justify-center gap-2 py-3" style={{ borderLeft: '1px solid var(--border)' }}>
                            <span className="h-2.5 w-2.5 shrink-0 rounded-full" style={{ background: coluna.cor }} />
                            <span className="truncate text-sm font-semibold text-primary">{coluna.nome}</span>
                            <span className="text-xs" style={{ color: 'var(--text-3)' }}>{total} {total === 1 ? 'horário' : 'horários'}</span>
                        </div>
                    );
                })}
            </div>

            <div ref={bodyRef} className="flex-1 overflow-y-auto overscroll-contain">
                <div className="flex" style={{ height: TOTAL_HEIGHT }}>
                    <div style={{ width: 52, flexShrink: 0, position: 'relative' }}>
                        {HOURS.slice(0, -1).map(h => (
                            <div key={h} className="absolute right-2 font-mono" style={{ top: Math.max(2, (h - faixa.inicio) * PX_PER_HOUR - 7), fontSize: 10, color: 'var(--text-3)' }}>
                                {String(h).padStart(2, '0')}:00
                            </div>
                        ))}
                    </div>

                    {colunas.map(coluna => {
                        const eventos = filtrarPorProfissional
                            ? eventosDoDia.filter(a => a.profissional_id === coluna.id || a.profissional_id === null)
                            : eventosDoDia;
                        return (
                            <div
                                key={coluna.id}
                                style={{
                                    flex: 1,
                                    position: 'relative',
                                    borderLeft: '1px solid var(--border)',
                                    background: isHoje ? 'rgba(0,168,132,0.02)' : undefined,
                                }}
                            >
                                {HOURS.slice(0, -1).map(h => (
                                    <div
                                        key={h}
                                        onClick={() => onSlotClick(iso, `${String(h).padStart(2, '0')}:00`, coluna.id)}
                                        className="absolute left-0 right-0 cursor-pointer transition-colors hover:bg-(--accent-light)"
                                        title={`Agendar com ${coluna.nome} às ${String(h).padStart(2, '0')}:00`}
                                        style={{ top: (h - faixa.inicio) * PX_PER_HOUR, height: PX_PER_HOUR, borderTop: '1px solid var(--border)' }}
                                    />
                                ))}
                                {eventos.map(a => (
                                    <EventBlock key={`${a.tipo}-${a.id}`} event={a} dayEvents={eventos} onClick={onDetalhe} />
                                ))}
                                {isHoje && <NowIndicator />}
                            </div>
                        );
                    })}
                </div>
            </div>
        </div>
    );
}

// ─── Day Timeline (mobile) ────────────────────────────────────────────────────

interface Expediente {
    tipo: 'profissional' | 'recurso';
    id: number;
    dia_semana: number;
    inicio: string | null;
    fim: string | null;
    pausa_inicio: string | null;
    pausa_fim: string | null;
}

interface HorarioLivre {
    inicio: number; // minutos do dia
    fim: number;
    entidadeId: number;
    entidadeNome: string;
}

const paraMinutos = (h: string | null): number | null => {
    if (!h) return null;
    const [hh, mm] = h.split(':').map(Number);
    return Number.isFinite(hh) && Number.isFinite(mm) ? hh * 60 + mm : null;
};

const paraHora = (min: number) => `${String(Math.floor(min / 60)).padStart(2, '0')}:${String(min % 60).padStart(2, '0')}`;

/** Tira de [ini, fim] os trechos ocupados; devolve o que sobra, em ordem. */
function subtrair(faixas: [number, number][], ocupados: [number, number][]): [number, number][] {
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
function horariosLivres(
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

function DayTimeline({
    dia,
    agendamentos,
    livres,
    mostrarQuem,
    onDetalhe,
    onNovo,
    loading,
}: {
    dia: Date;
    agendamentos: AgendamentoCalendario[];
    livres: HorarioLivre[];
    /** Na visão de todos, cada vaga diz de quem é. */
    mostrarQuem: boolean;
    onDetalhe: (a: AgendamentoCalendario) => void;
    onNovo: (hora: string, entidadeId?: number) => void;
    loading: boolean;
}) {
    const iso = toISO(dia);
    const dayEvents = agendamentos
        .filter(a => getDateSP(a.start) === iso)
        .sort((a, b) => a.start.localeCompare(b.start));

    if (loading) {
        return (
            <div className="flex min-h-[50vh] items-center justify-center">
                <svg className="h-5 w-5 animate-spin" fill="none" viewBox="0 0 24 24" style={{ color: 'var(--text-3)' }}>
                    <circle className="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" strokeWidth="4" />
                    <path className="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" />
                </svg>
            </div>
        );
    }

    if (dayEvents.length === 0 && livres.length === 0) {
        return (
            <div className="flex min-h-[50vh] flex-col items-center justify-center gap-3 px-6 pb-20 text-center">
                <p className="text-sm font-medium text-primary">Nenhum horário neste dia</p>
                <p className="text-xs" style={{ color: 'var(--text-3)' }}>Sem agendamentos e sem expediente livre. Dá para marcar fora do horário pelo botão abaixo.</p>
            </div>
        );
    }

    type Item = { tipo: 'evento'; inicio: number; evento: AgendamentoCalendario } | { tipo: 'livre'; inicio: number; livre: HorarioLivre };
    const itens: Item[] = [
        ...dayEvents.map(e => ({ tipo: 'evento' as const, inicio: getMinutosSP(e.start), evento: e })),
        ...livres.map(l => ({ tipo: 'livre' as const, inicio: l.inicio, livre: l })),
    ].sort((x, y) => x.inicio - y.inicio || (x.tipo === 'evento' ? -1 : 1));

    return (
        <div className="space-y-2 px-4 py-3 pb-28">
            {itens.map(item => {
                if (item.tipo === 'livre') {
                    const l = item.livre;
                    const cor = corDaEquipe(l.entidadeId);
                    return (
                        <button
                            key={`livre-${l.entidadeId}-${l.inicio}`}
                            type="button"
                            onClick={() => onNovo(paraHora(l.inicio), l.entidadeId)}
                            className="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left transition-colors hover:bg-(--bg-surface-2) active:scale-[0.99]"
                            style={{ border: '1px dashed var(--border-strong)' }}
                        >
                            <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full" style={{ background: 'var(--jade-light)', color: 'var(--jade)' }} aria-hidden>
                                <svg width={14} height={14} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round"><path d="M12 5v14M5 12h14" /></svg>
                            </span>
                            <span className="min-w-0 flex-1">
                                <span className="block text-sm font-medium text-primary">
                                    Livre · {paraHora(l.inicio)} – {paraHora(l.fim)}
                                </span>
                                {mostrarQuem && (
                                    <span className="mt-0.5 flex items-center gap-1.5 text-xs" style={{ color: 'var(--text-3)' }}>
                                        <span className="h-1.5 w-1.5 rounded-full" style={{ background: cor.accent }} />
                                        {l.entidadeNome}
                                    </span>
                                )}
                            </span>
                            <span className="shrink-0 text-xs font-semibold" style={{ color: 'var(--accent)' }}>Agendar</span>
                        </button>
                    );
                }

                const a = item.evento;
                const { accent, bg, text } = slotColor(a);
                const initials = iniciais(a.title);
                return (
                    <button
                        key={`${a.tipo}-${a.id}`}
                        onClick={() => onDetalhe(a)}
                        className="flex w-full items-center gap-3 overflow-hidden rounded-xl px-3 py-3 text-left transition-opacity hover:opacity-80"
                        style={{ background: bg, borderLeft: `4px solid ${accent}` }}
                    >
                        <div
                            className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-xs font-bold"
                            style={{ background: `color-mix(in srgb, ${accent} 19%, transparent)`, color: accent }}
                        >
                            {a.tipo !== 'agendamento' ? (
                                <svg width={16} height={16} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
                                    <rect x="5" y="10" width="14" height="10" rx="2" /><path d="M8 10V7a4 4 0 0 1 8 0v3" />
                                </svg>
                            ) : initials}
                        </div>
                        <div className="min-w-0 flex-1">
                            <p className="truncate text-sm font-semibold" style={{ color: text }}>
                                {a.title}
                            </p>
                            <p className="text-xs opacity-80" style={{ color: text }}>
                                {fmtHora(a.start)} – {fmtHora(a.end)}{a.servico_nome ? ` · ${a.servico_nome}` : ''}
                            </p>
                            {a.profissional_nome && (
                                <p className="mt-0.5 flex items-center gap-1 text-[11px] opacity-70" style={{ color: text }}>
                                    <span className="h-1.5 w-1.5 rounded-full" style={{ background: professionalColor(a.profissional_id).accent }} />
                                    {a.profissional_nome}
                                </p>
                            )}
                        </div>
                        <svg
                            width={14} height={14} viewBox="0 0 24 24" fill="none"
                            stroke="currentColor" strokeWidth="2"
                            style={{ color: text, opacity: 0.4, flexShrink: 0 }}
                        >
                            <path d="M9 18l6-6-6-6" />
                        </svg>
                    </button>
                );
            })}
        </div>
    );
}

// ─── Detail Modal ─────────────────────────────────────────────────────────────

function DetalheModal({
    detalhe,
    onClose,
    onConcluir,
    onMarcarFalta,
    onCancelar,
    onSalvar,
}: {
    detalhe: AgendamentoCalendario;
    onClose: () => void;
    onConcluir: (id: number) => void;
    onMarcarFalta: (id: number) => void;
    onCancelar: (id: number, escopo?: 'este' | 'serie') => void;
    onSalvar: (id: number, dados: { cliente_nome: string; cliente_telefone: string; inicio: string; fim: string; status: string }) => void;
}) {
    const [editando, setEditando]   = useState(false);
    const [salvando, setSalvando]   = useState(false);
    const [form, setForm] = useState({
        cliente_nome:     detalhe.title,
        cliente_telefone: detalhe.telefone,
        inicio:           toLocalDateTimeInput(detalhe.start),
        fim:              detalhe.end ? toLocalDateTimeInput(detalhe.end) : '',
        status:           detalhe.status,
    });
    const nomeRef = useRef<HTMLInputElement>(null);
    const telefoneValido = isValidPhone(form.cliente_telefone);
    // Falta só depois do horário de início; vale também para o que a rotina já concluiu.
    const podeMarcarFalta = !detalhe.no_show
        && (detalhe.status === 'confirmado' || detalhe.status === 'concluido')
        && new Date(detalhe.start).getTime() < Date.now();

    useEffect(() => {
        if (editando) nomeRef.current?.focus();
    }, [editando]);

    const salvar = () => {
        setSalvando(true);
        onSalvar(detalhe.id, {
            cliente_nome:     form.cliente_nome,
            cliente_telefone: form.cliente_telefone,
            inicio:           form.inicio + ':00',
            fim:              form.fim + ':00',
            status:           form.status,
        });
    };

    const { accent } = slotColor(detalhe);

    return (
        <Modal show maxWidth="sm" onClose={onClose}>
            <div className="overflow-hidden">
                {/* Accent top bar */}
                <div style={{ height: 3, background: accent }} />

                <div className="p-6">
                    <div className="mb-4 flex items-start justify-between">
                        <div>
                            <h3 className="text-xl font-semibold text-primary font-titulo">
                                {editando ? 'Editar agendamento' : detalhe.title}
                            </h3>
                            {!editando && (
                                <p className="text-sm" style={{ color: 'var(--text-3)' }}>{detalhe.telefone}</p>
                            )}
                            {!editando && detalhe.serie_id && (
                                <span className="badge badge-blue mt-1">Horário fixo</span>
                            )}
                        </div>
                        <button
                            type="button"
                            onClick={onClose}
                            aria-label="Fechar detalhes do agendamento"
                            className="flex h-10 w-10 items-center justify-center rounded-full transition-colors hover:bg-(--bg-surface-2)"
                            style={{ color: 'var(--text-3)' }}
                        >
                            <svg width={14} height={14} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round">
                                <path d="M18 6L6 18M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    {editando ? (
                        <div className="space-y-3">
                            <div>
                                <label className="label mb-1" htmlFor="detalhe-agendamento-cliente">Nome do cliente</label>
                                <input id="detalhe-agendamento-cliente" ref={nomeRef} value={form.cliente_nome} onChange={e => setForm(f => ({ ...f, cliente_nome: e.target.value }))} className="input" />
                            </div>
                            <div>
                                <label className="label mb-1" htmlFor="detalhe-agendamento-telefone">Telefone</label>
                                <input
                                    id="detalhe-agendamento-telefone"
                                    value={form.cliente_telefone}
                                    onChange={e => setForm(f => ({ ...f, cliente_telefone: normalizePhone(e.target.value) }))}
                                    className="input"
                                    inputMode="tel"
                                    autoComplete="tel"
                                    maxLength={13}
                                    aria-invalid={!telefoneValido}
                                />
                                {!telefoneValido && (
                                    <p className="mt-1 text-xs" style={{ color: 'var(--danger-text)' }}>
                                        Informe o telefone com DDD, por exemplo: 54999999999.
                                    </p>
                                )}
                            </div>
                            <div>
                                <label className="label mb-1" htmlFor="detalhe-agendamento-inicio">Início</label>
                                <input id="detalhe-agendamento-inicio" type="datetime-local" value={form.inicio} onChange={e => setForm(f => ({ ...f, inicio: e.target.value }))} className="input" />
                            </div>
                            <div>
                                <label className="label mb-1" htmlFor="detalhe-agendamento-fim">Término</label>
                                <input id="detalhe-agendamento-fim" type="datetime-local" value={form.fim} onChange={e => setForm(f => ({ ...f, fim: e.target.value }))} className="input" />
                            </div>
                            <div>
                                <label className="label mb-1" htmlFor="detalhe-agendamento-status">Status</label>
                                <select id="detalhe-agendamento-status" value={form.status} onChange={e => setForm(f => ({ ...f, status: e.target.value as typeof f.status }))} className="input">
                                    <option value="confirmado">Confirmado</option>
                                    <option value="concluido">Concluído</option>
                                    <option value="cancelado">Cancelado</option>
                                </select>
                            </div>
                            <div className="flex gap-2 pt-1">
                                <button onClick={() => setEditando(false)} className="btn-secondary flex-1 justify-center text-xs py-2">Voltar</button>
                                <button
                                    onClick={salvar}
                                    disabled={salvando || !form.cliente_nome || !telefoneValido || !form.inicio || !form.fim}
                                    className="btn-primary flex-1 justify-center text-xs py-2"
                                >
                                    {salvando ? 'Salvando…' : 'Salvar'}
                                </button>
                            </div>
                        </div>
                    ) : (
                        <>
                            <div className="space-y-2 text-sm">
                                <div className="flex justify-between">
                                    <span style={{ color: 'var(--text-3)' }}>Horário</span>
                                    <span className="font-medium text-primary">{fmtHora(detalhe.start)} – {fmtHora(detalhe.end)}</span>
                                </div>
                                {detalhe.profissional_nome && (
                                    <div className="flex justify-between gap-4">
                                        <span style={{ color: 'var(--text-3)' }}>Profissional</span>
                                        <span className="flex items-center gap-1.5 text-right" style={{ color: 'var(--text-2)' }}>
                                            <span className="h-2 w-2 rounded-full" style={{ background: professionalColor(detalhe.profissional_id).accent }} />
                                            {detalhe.profissional_nome}
                                        </span>
                                    </div>
                                )}
                                {detalhe.servico_nome && (
                                    <div className="flex justify-between gap-4">
                                        <span style={{ color: 'var(--text-3)' }}>Serviço</span>
                                        <span className="text-right" style={{ color: 'var(--text-2)' }}>{detalhe.servico_nome}</span>
                                    </div>
                                )}
                                <div className="flex justify-between">
                                    <span style={{ color: 'var(--text-3)' }}>Origem</span>
                                    <span style={{ color: 'var(--text-2)' }}>
                                        {rotuloOrigem(detalhe.origem)}
                                    </span>
                                </div>
                                {detalhe.valor_total != null && (
                                    <div className="flex justify-between">
                                        <span style={{ color: 'var(--text-3)' }}>Valor</span>
                                        <span className="font-medium text-primary">
                                            {Number(detalhe.valor_total).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })}
                                        </span>
                                    </div>
                                )}
                                <div className="flex justify-between">
                                    <span style={{ color: 'var(--text-3)' }}>Status</span>
                                    <StatusBadge tone={detalhe.no_show ? 'warning' : detalhe.status === 'confirmado' ? 'success' : detalhe.status === 'cancelado' ? 'danger' : 'neutral'} dot>
                                        {detalhe.no_show ? 'faltou' : detalhe.status}
                                    </StatusBadge>
                                </div>
                            </div>

                            <div className="mt-5 flex flex-wrap gap-2">
                                <a href={`tel:${detalhe.telefone}`} className="btn-secondary flex-1 justify-center text-xs py-2">
                                    Ligar
                                </a>
                                <button onClick={() => setEditando(true)} className="btn-secondary flex-1 justify-center text-xs py-2">
                                    Editar
                                </button>
                                {podeMarcarFalta && (
                                    <button onClick={() => onMarcarFalta(detalhe.id)} className="btn-secondary flex-1 justify-center text-xs py-2">
                                        Marcar falta
                                    </button>
                                )}
                                {detalhe.status === 'confirmado' && (
                                    <>
                                        <button onClick={() => onConcluir(detalhe.id)} className="btn-secondary flex-1 justify-center text-xs py-2">
                                            Concluir
                                        </button>
                                        {detalhe.serie_id ? (
                                            <>
                                                <button onClick={() => onCancelar(detalhe.id, 'este')} className="btn-danger flex-1 justify-center text-xs py-2">
                                                    Cancelar só este
                                                </button>
                                                <button
                                                    onClick={() => {
                                                        if (window.confirm('Cancelar este e todos os próximos horários fixos deste cliente?')) onCancelar(detalhe.id, 'serie');
                                                    }}
                                                    className="btn-danger w-full justify-center text-xs py-2"
                                                >
                                                    Encerrar horário fixo
                                                </button>
                                            </>
                                        ) : (
                                            <button onClick={() => onCancelar(detalhe.id)} className="btn-danger flex-1 justify-center text-xs py-2">
                                                Cancelar
                                            </button>
                                        )}
                                    </>
                                )}
                            </div>
                        </>
                    )}
                </div>
            </div>
        </Modal>
    );
}

// ─── Main ─────────────────────────────────────────────────────────────────────

export default function Agenda({ tenant, agenda, recursos, profissionais, servicos, faixa_horaria, expediente = [] }: Props) {
    const usaRecursos = agenda.modo === 'recurso';
    const entidades = useMemo<EntidadeAgenda[]>(() =>
        usaRecursos
            ? recursos.map(r => ({ id: r.id, nome: r.nome, tipo: 'recurso' as const, cor: corDaEquipe(r.id).accent }))
            : profissionais.map(p => ({ id: p.id, nome: p.nome, tipo: 'profissional' as const, cor: professionalColor(p.id).accent })),
    [profissionais, recursos, usaRecursos]);

    const temVisaoGeral = !usaRecursos && profissionais.length > 1;
    // Desktop: "dia" mostra uma coluna por profissional (padrão com equipe);
    // "semana" mantém a grade semanal. A escolha fica salva no navegador.
    const [visaoDesktop, setVisaoDesktop] = useState<'dia' | 'semana'>(() => {
        const salva = typeof window !== 'undefined' ? window.localStorage.getItem('agendou:agenda-visao') : null;
        if (salva === 'dia' || salva === 'semana') return salva;
        return temVisaoGeral ? 'dia' : 'semana';
    });
    const escolherVisao = (visao: 'dia' | 'semana') => {
        setVisaoDesktop(visao);
        window.localStorage.setItem('agendou:agenda-visao', visao);
    };

    const [semana, setSemana]         = useState(() => startOfWeek(new Date()));
    const [diaAtivo, setDiaAtivo]     = useState(() => new Date());
    const [calendarioMobileAberto, setCalendarioMobileAberto] = useState(false);
    // No celular a agenda rola a página inteira, como as outras telas. A tela
    // fixa com rolagem interna fica só para a grade da semana no computador.
    const [telaFixa, setTelaFixa] = useState(() => typeof window !== 'undefined' && window.matchMedia('(min-width: 1024px)').matches);
    useEffect(() => {
        const mq = window.matchMedia('(min-width: 1024px)');
        const atualizar = () => setTelaFixa(mq.matches);
        mq.addEventListener('change', atualizar);
        return () => mq.removeEventListener('change', atualizar);
    }, []);
    const [entidadeId, setEntidadeId] = useState<number>(() => temVisaoGeral ? ALL_PROFESSIONALS_ID : (entidades[0]?.id ?? 0));
    const [agendamentos, setAgs]      = useState<AgendamentoCalendario[]>([]);

    // Horas do expediente, ampliadas se algum horário marcado cair fora delas
    // (ex.: reserva às 22h numa quadra), para nada ficar escondido.
    const faixa = useMemo<Faixa>(() => {
        const base = faixa_horaria ?? FAIXA_PADRAO;
        let inicio = base.inicio;
        let fim = base.fim;
        for (const a of agendamentos) {
            inicio = Math.min(inicio, Math.floor(getMinutosSP(a.start) / 60));
            fim = Math.max(fim, Math.ceil(minutoFim(a) / 60));
        }
        return { inicio: Math.max(0, inicio), fim: Math.min(24, Math.max(fim, inicio + 1)) };
    }, [faixa_horaria, agendamentos]);
    const [loading, setLoading]       = useState(false);
    const [detalhe, setDetalhe]       = useState<AgendamentoCalendario | null>(null);
    const [detalheBloqueio, setDetalheBloqueio] = useState<AgendamentoCalendario | null>(null);
    const [modalNova, setModalNova]   = useState<{ data: string; hora: string; profissionalId?: number } | null>(null);
    const [modalBloqueio, setModalBloqueio] = useState<{ data: string; hora: string } | null>(null);
    const [bloqueioForm, setBloqueioForm] = useState({ fim: '10:00', motivo: '' });
    const [bloqueioEntidadeId, setBloqueioEntidadeId] = useState<number>(() => entidades[0]?.id ?? 0);
    const [erroBloqueio, setErroBloqueio] = useState<string | null>(null);
    const [novaForm, setNovaForm]     = useState({ nome: '', tel: '', fim: '', obs: '', servicoId: 0, extras: [] as number[], repetir: '' as Repeticao, repeticoes: '' });
    const [clientesEncontrados, setClientesEncontrados] = useState<ClienteBusca[]>([]);
    const [buscandoCliente, setBuscandoCliente] = useState(false);
    const [clienteSelecionadoId, setClienteSelecionadoId] = useState<number | null>(null);
    const clienteBuscaTimer = useRef<number | null>(null);
    const [novoProfissionalId, setNovoProfissionalId] = useState<number>(() => profissionais[0]?.id ?? 0);
    const [novoRecursoId, setNovoRecursoId] = useState<number>(() => recursos[0]?.id ?? 0);
    const [salvando, setSalvando]     = useState(false);
    const [erroReserva, setErroReserva] = useState<string | null>(null);
    const telefoneValido = isValidPhone(novaForm.tel);

    const pesquisarCliente = (valor: string) => {
        setClienteSelecionadoId(null);
        if (clienteBuscaTimer.current) window.clearTimeout(clienteBuscaTimer.current);

        const termo = valor.trim();
        if (termo.length < 2) {
            setClientesEncontrados([]);
            setBuscandoCliente(false);
            return;
        }

        setBuscandoCliente(true);
        clienteBuscaTimer.current = window.setTimeout(async () => {
            try {
                const response = await fetch(`${route('tenant.clientes.search')}?q=${encodeURIComponent(termo)}`, {
                    headers: { Accept: 'application/json' },
                });
                const payload = await response.json() as { clientes?: ClienteBusca[] };
                setClientesEncontrados(response.ok ? (payload.clientes ?? []) : []);
            } catch {
                setClientesEncontrados([]);
            } finally {
                setBuscandoCliente(false);
            }
        }, 300);
    };

    const selecionarCliente = (cliente: ClienteBusca) => {
        setClienteSelecionadoId(cliente.id);
        setNovaForm(form => ({ ...form, nome: cliente.nome, tel: normalizePhone(cliente.telefone) }));
        setClientesEncontrados([]);
    };

    const abrirBloqueio = (data: string, hora: string) => {
        setBloqueioEntidadeId(entidadeId || entidades[0]?.id || 0);
        setBloqueioForm({ fim: addMinutesToTime(hora, 60), motivo: '' });
        setErroBloqueio(null);
        setModalBloqueio({ data, hora });
    };

    const abrirDetalhe = (evento: AgendamentoCalendario) => {
        // O almoço é configurado em Profissionais → Horários; aqui só aparece.
        if (evento.tipo === 'intervalo') return;
        if (evento.tipo === 'bloqueio') setDetalheBloqueio(evento);
        else setDetalhe(evento);
    };

    const tipoEntidade = useMemo(
        () => entidades.find(e => e.id === entidadeId)?.tipo ?? (usaRecursos ? 'recurso' : 'profissional'),
        [entidades, entidadeId, usaRecursos],
    );

    // Vagas do dia para a lista do celular: da pessoa/espaço escolhido ou de todos.
    const livresDoDia = useMemo(() => {
        const alvo = entidadeId === ALL_PROFESSIONALS_ID ? entidades : entidades.filter(e => e.id === entidadeId);
        const duracoes = servicos.map(s => s.duracao_minutos).filter(d => d > 0);
        const duracaoMinima = duracoes.length > 0 ? Math.min(...duracoes) : 30;
        return horariosLivres(diaAtivo, alvo, expediente, agendamentos, duracaoMinima);
    }, [agendamentos, diaAtivo, entidadeId, entidades, expediente, servicos]);

    const servicosDisponiveis = useMemo(() => servicos.filter(servico =>
        (tipoEntidade === 'recurso' || servico.profissional_ids.length === 0 || servico.profissional_ids.includes(novoProfissionalId))
        && (tipoEntidade === 'profissional' || servico.recurso_ids.length === 0 || servico.recurso_ids.includes(novoRecursoId))
    ), [novoProfissionalId, novoRecursoId, servicos, tipoEntidade]);

    // Término = soma dos serviços com a duração própria do profissional.
    const fimPara = (servicoIds: number[], profissionalId: number, padrao: string) => {
        const ids = servicoIds.filter(Boolean);
        if (!modalNova || ids.length === 0) return padrao;
        return addMinutesToTime(modalNova.hora, resumoServicos(ids, servicos, profissionalId).duracao);
    };

    const atualizarServico = (servicoId: number) => {
        setNovaForm(form => {
            const extras = form.extras.filter(id => id !== servicoId);
            return { ...form, servicoId, extras, fim: fimPara([servicoId, ...extras], novoProfissionalId, form.fim) };
        });
    };

    const atualizarExtras = (extras: number[]) => {
        setNovaForm(form => ({ ...form, extras, fim: fimPara([form.servicoId, ...extras], novoProfissionalId, form.fim) }));
    };

    const atualizarProfissional = (profissionalId: number) => {
        setNovoProfissionalId(profissionalId);
        const opcoes = servicos.filter(servico =>
            servico.profissional_ids.length === 0 || servico.profissional_ids.includes(profissionalId)
        );
        const servico = opcoes[0];
        setNovaForm(form => ({
            ...form,
            servicoId: servico?.id ?? 0,
            extras: [],
            fim: modalNova
                ? (servico ? fimPara([servico.id], profissionalId, form.fim) : addMinutesToTime(modalNova.hora, 30))
                : form.fim,
        }));
    };

    const dias = useMemo(() => Array.from({ length: 7 }, (_, i) => addDays(semana, i)), [semana]);

    const dotDates = useMemo(() => {
        const s = new Set<string>();
        agendamentos.filter(a => a.tipo !== 'intervalo').forEach(a => s.add(getDateSP(a.start)));
        return s;
    }, [agendamentos]);

    const carregar = useCallback(() => {
        if (entidades.length === 0) return;
        setLoading(true);
        const inicio = semana;
        const fim    = addDays(addDays(inicio, 6), 1);
        const param  = tipoEntidade === 'recurso'
            ? `recurso_id=${entidadeId}`
            : entidadeId === ALL_PROFESSIONALS_ID
                ? 'todos_profissionais=1'
                : `profissional_id=${entidadeId}`;
        fetch(
            route('tenant.agenda.disponibilidade') +
            `?${param}&data_inicio=${toISO(inicio)}&data_fim=${toISO(fim)}`,
            { headers: { 'X-Requested-With': 'XMLHttpRequest' } },
        )
            .then(r => r.json())
            .then(setAgs)
            .finally(() => setLoading(false));
    }, [entidadeId, entidades.length, tipoEntidade, semana]);

    useEffect(() => { carregar(); }, [carregar]);

    useEffect(() => {
        if (!modalNova) return;

        setNovaForm(form => {
            const servicoInicial = servicosDisponiveis.find(servico => servico.id === form.servicoId)
                ?? servicosDisponiveis[0];
            const profissionalInicial = tipoEntidade === 'profissional' ? (modalNova.profissionalId || entidadeId || profissionais[0]?.id || 0) : 0;
            return {
                ...form,
                servicoId: servicoInicial?.id ?? 0,
                extras: [],
                fim: servicoInicial
                    ? addMinutesToTime(modalNova.hora, resumoServicos([servicoInicial.id], servicos, profissionalInicial).duracao)
                    : addMinutesToTime(modalNova.hora, 30),
            };
        });
        if (tipoEntidade === 'profissional') {
            setNovoProfissionalId(modalNova.profissionalId || entidadeId || profissionais[0]?.id || 0);
        }
        setErroReserva(null);
    }, [entidadeId, modalNova, profissionais, servicos, servicosDisponiveis, tipoEntidade]);

    const navegarDia = (d: Date) => {
        setDiaAtivo(d);
        setSemana(startOfWeek(d));
        setCalendarioMobileAberto(false);
    };

    const horaInicialReserva = () => {
        if (toISO(diaAtivo) !== getDateSP(new Date().toISOString())) return '09:00';

        const agora = getMinutosSP(new Date().toISOString());
        const proximoIntervalo = Math.ceil(agora / 30) * 30;
        const minutos = Math.min(Math.max(proximoIntervalo, faixa.inicio * 60), (faixa.fim - 1) * 60);

        return `${String(Math.floor(minutos / 60)).padStart(2, '0')}:${String(minutos % 60).padStart(2, '0')}`;
    };

    // O "+" da barra de baixo, na agenda, abre o agendamento no dia que está na tela.
    useEffect(() => {
        const abrir = () => {
            if (entidades.length > 0) setModalNova({ data: toISO(diaAtivo), hora: horaInicialReserva() });
        };
        window.addEventListener('agenda:novo', abrir);
        return () => window.removeEventListener('agenda:novo', abrir);
    });

    const prevWeek = () => { const s = addDays(semana, -7); setSemana(s); setDiaAtivo(s); };
    const nextWeek = () => { const s = addDays(semana,  7); setSemana(s); setDiaAtivo(s); };
    const irDia = (delta: number) => { const d = addDays(diaAtivo, delta); setDiaAtivo(d); setSemana(startOfWeek(d)); };
    const anteriorDesktop = () => (visaoDesktop === 'dia' ? irDia(-1) : prevWeek());
    const proximoDesktop = () => (visaoDesktop === 'dia' ? irDia(1) : nextWeek());
    const goToday  = () => { const t = new Date(); setSemana(startOfWeek(t)); setDiaAtivo(t); };

    const cancelar = (id: number, escopo: 'este' | 'serie' = 'este') => {
        router.patch(route('tenant.agendamentos.cancelar', id), { escopo }, {
            onSuccess: () => { setDetalhe(null); carregar(); },
        });
    };
    const concluir = (id: number) => {
        router.patch(route('tenant.agendamentos.concluir', id), {}, {
            onSuccess: () => { setDetalhe(null); carregar(); },
        });
    };
    const marcarFalta = (id: number) => {
        router.patch(route('tenant.agendamentos.no-show', id), {}, {
            onSuccess: () => { setDetalhe(null); carregar(); },
        });
    };
    const salvarEdicao = (id: number, dados: { cliente_nome: string; cliente_telefone: string; inicio: string; fim: string; status: string }) => {
        router.put(route('tenant.agendamentos.update', id), dados, {
            onSuccess: () => { setDetalhe(null); carregar(); },
        });
    };

    const criarReserva = () => {
        const servico = servicos.find(item => item.id === novaForm.servicoId);
        const requerProfissional = servico?.requer_profissional ?? tipoEntidade === 'profissional';
        const requerRecurso = servico?.requer_recurso ?? tipoEntidade === 'recurso';
        if (!modalNova || (requerProfissional && !novoProfissionalId) || (requerRecurso && !(tipoEntidade === 'recurso' ? entidadeId : novoRecursoId))) return;
        if (!telefoneValido) {
            setErroReserva('Informe um telefone válido com DDD, por exemplo: 54999999999.');
            return;
        }
        setSalvando(true);
        setErroReserva(null);
        const base = {
            cliente_nome:      novaForm.nome,
            cliente_telefone:  normalizePhone(novaForm.tel),
            inicio:            `${modalNova.data}T${modalNova.hora}:00`,
            fim:               novaForm.fim
                ? `${modalNova.data}T${novaForm.fim}:00`
                : `${modalNova.data}T${addMinutesToTime(modalNova.hora, 30)}:00`,
            observacoes:       novaForm.obs,
            servico_id:        novaForm.servicoId || undefined,
            servico_ids:       novaForm.servicoId ? [novaForm.servicoId, ...novaForm.extras] : [],
            notificar_cliente: false as boolean,
            ...(novaForm.repetir ? { repetir: novaForm.repetir, repeticoes: novaForm.repeticoes ? Number(novaForm.repeticoes) : null } : {}),
        };
        const payload = {
            ...base,
            ...(requerProfissional ? { profissional_id: novoProfissionalId } : {}),
            ...(requerRecurso ? { recurso_id: tipoEntidade === 'recurso' ? entidadeId : novoRecursoId } : {}),
        };

        router.post(route('tenant.agendamentos.store'), payload, {
            onSuccess: () => {
                setModalNova(null);
                setNovaForm({ nome: '', tel: '', fim: '', obs: '', servicoId: 0, extras: [], repetir: '', repeticoes: '' });
                setClientesEncontrados([]);
                setClienteSelecionadoId(null);
                carregar();
            },
            onError: errors => {
                const msg = Object.values(errors)[0] as string;
                setErroReserva(msg ?? 'Erro ao criar agendamento.');
            },
            onFinish: () => setSalvando(false),
        });
    };

    const criarBloqueio = () => {
        if (!modalBloqueio || !bloqueioEntidadeId) return;
        if (bloqueioForm.fim <= modalBloqueio.hora) {
            setErroBloqueio('O término deve ser posterior ao início.');
            return;
        }

        setSalvando(true);
        setErroBloqueio(null);
        const entidade = entidades.find(item => item.id === bloqueioEntidadeId);
        const payload = {
            inicio: `${modalBloqueio.data}T${modalBloqueio.hora}:00`,
            fim: `${modalBloqueio.data}T${bloqueioForm.fim}:00`,
            motivo: bloqueioForm.motivo,
            ...(entidade?.tipo === 'recurso'
                ? { recurso_id: bloqueioEntidadeId }
                : { profissional_id: bloqueioEntidadeId }),
        };

        router.post(route('tenant.agenda.bloqueios.store'), payload, {
            onSuccess: () => {
                setModalBloqueio(null);
                carregar();
            },
            onError: errors => setErroBloqueio((Object.values(errors)[0] as string) ?? 'Erro ao bloquear horário.'),
            onFinish: () => setSalvando(false),
        });
    };

    const removerBloqueio = (id: number) => {
        if (!window.confirm('Remover este bloqueio e liberar o horário?')) return;
        router.delete(route('tenant.agenda.bloqueios.destroy', id), {
            onSuccess: () => {
                setDetalheBloqueio(null);
                carregar();
            },
        });
    };

    const fmtRange = () => {
        if (visaoDesktop === 'dia') {
            const texto = diaAtivo.toLocaleDateString('pt-BR', { weekday: 'short', day: 'numeric', month: 'short' });
            return texto.charAt(0).toUpperCase() + texto.slice(1);
        }
        const d0 = dias[0];
        const d6 = dias[6];
        const m0 = d0.toLocaleDateString('pt-BR', { month: 'short' });
        const m6 = d6.toLocaleDateString('pt-BR', { month: 'short', year: 'numeric' });
        return `${d0.getDate()} ${m0} – ${d6.getDate()} ${m6}`;
    };

    return (
        <FaixaContext.Provider value={faixa}>
        <AppLayout fullHeight={telaFixa}>
            <Head title="Agenda" />
            <div className={telaFixa ? 'contents' : '-mx-4 -mt-4 sm:-mx-6 sm:-mt-6'}>
            <AgendaViewTabs active="calendar" />

            {/* ───────────── Mobile ───────────── */}
            <div className={telaFixa ? 'hidden' : 'flex flex-col lg:hidden'}>
                {/* Topo fixo ao rolar: navegação do dia, calendário e profissionais */}
                <div className="glass-bar sticky top-14 z-[5] shrink-0" style={{ borderBottom: '1px solid var(--border)' }}>
                    {/* Day navigation row */}
                    <div className="flex items-center gap-2 px-4 py-3">
                        <button
                            onClick={() => navegarDia(addDays(diaAtivo, -1))}
                            aria-label="Dia anterior"
                            className="flex h-10 w-10 items-center justify-center rounded-lg transition-colors hover:bg-(--bg-surface-2)"
                            style={{ color: 'var(--text-3)' }}
                        >
                            <svg width={13} height={13} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round">
                                <path d="M15 18l-6-6 6-6" />
                            </svg>
                        </button>
                        <button
                            type="button"
                            onClick={() => setCalendarioMobileAberto(aberto => !aberto)}
                            aria-expanded={calendarioMobileAberto}
                            className="flex min-h-10 min-w-0 flex-1 items-center justify-center gap-2 rounded-lg px-2 text-center text-[13px] font-semibold text-primary hover:bg-(--bg-surface-2)"
                        >
                            <svg width={14} height={14} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden>
                                <rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 11h18"/>
                            </svg>
                            <span className="truncate">{fmtDiaLongo(diaAtivo)}</span>
                        </button>
                        <button
                            onClick={() => navegarDia(addDays(diaAtivo, 1))}
                            aria-label="Próximo dia"
                            className="flex h-10 w-10 items-center justify-center rounded-lg transition-colors hover:bg-(--bg-surface-2)"
                            style={{ color: 'var(--text-3)' }}
                        >
                            <svg width={13} height={13} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round">
                                <path d="M9 18l6-6-6-6" />
                            </svg>
                        </button>
                        {entidades.length > 0 && (
                            <button
                                type="button"
                                onClick={() => abrirBloqueio(toISO(diaAtivo), horaInicialReserva())}
                                aria-label="Bloquear horário"
                                title="Bloquear horário"
                                className="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg transition-colors hover:bg-(--bg-surface-2)"
                                style={{ color: 'var(--text-2)', border: '1px solid var(--border)' }}
                            >
                                <svg width={15} height={15} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden>
                                    <rect x="5" y="10" width="14" height="10" rx="2" /><path d="M8 10V7a4 4 0 0 1 8 0v3" />
                                </svg>
                            </button>
                        )}
                    </div>

                    {calendarioMobileAberto && (
                        <div style={{ borderTop: '1px solid var(--border)' }}>
                            <MiniCalendar selected={diaAtivo} onSelect={navegarDia} dotDates={dotDates} />
                        </div>
                    )}

                    {/* Entity pills */}
                    {entidades.length > 1 && (
                        <div className="flex gap-2 overflow-x-auto scroll-hidden px-4 pb-3">
                            {temVisaoGeral && (
                                <button
                                    onClick={() => setEntidadeId(ALL_PROFESSIONALS_ID)}
                                    className="flex min-h-10 shrink-0 items-center rounded-full px-3 py-1.5 text-xs font-medium transition-all"
                                    style={{
                                        background: entidadeId === ALL_PROFESSIONALS_ID ? 'var(--jade)' : 'var(--bg-surface-2)',
                                        color: entidadeId === ALL_PROFESSIONALS_ID ? 'var(--accent-contrast)' : 'var(--text-2)',
                                    }}
                                >
                                    Todos
                                </button>
                            )}
                            {entidades.map(e => (
                                <button
                                    key={e.id}
                                    onClick={() => setEntidadeId(e.id)}
                                    className="flex min-h-10 shrink-0 items-center rounded-full px-3 py-1.5 text-xs font-medium transition-all"
                                    style={{
                                        background: entidadeId === e.id ? 'var(--jade)' : 'var(--bg-surface-2)',
                                        color: entidadeId === e.id ? 'var(--accent-contrast)' : 'var(--text-2)',
                                    }}
                                >
                                    <span className="mr-1.5 h-2 w-2 rounded-full" style={{ background: e.cor }} />
                                    {e.nome}
                                </button>
                            ))}
                        </div>
                    )}
                </div>

                {entidades.length === 0 ? (
                    <div className="flex min-h-[50vh] flex-col items-center justify-center gap-3 px-6 text-center">
                        <p className="font-medium text-primary">{usaRecursos ? 'Cadastre sua primeira quadra' : 'Prepare a agenda'}</p>
                        <p className="text-sm" style={{ color: 'var(--text-3)' }}>
                            {usaRecursos
                                ? 'Antes de reservar um horário, informe a quadra, o valor e os horários disponíveis.'
                                : 'Cadastre quem atende e defina os horários disponíveis.'}
                        </p>
                        <Link href={route(usaRecursos ? 'tenant.recursos.index' : 'tenant.profissionais.index')} className="btn-primary min-h-11">
                            {usaRecursos ? 'Cadastrar quadra' : 'Configurar agenda'}
                        </Link>
                    </div>
                ) : (
                    <DayTimeline
                        dia={diaAtivo}
                        agendamentos={agendamentos}
                        livres={livresDoDia}
                        mostrarQuem={entidadeId === ALL_PROFESSIONALS_ID}
                        onDetalhe={abrirDetalhe}
                        onNovo={(hora, entidade) => setModalNova({
                            data: toISO(diaAtivo),
                            hora,
                            profissionalId: tipoEntidade === 'profissional' ? entidade : undefined,
                        })}
                        loading={loading}
                    />
                )}
            </div>

            {/* ───────────── Desktop ───────────── */}
            <div className={telaFixa ? 'flex flex-1 overflow-hidden' : 'hidden'}>
                {/* Left panel */}
                <aside
                    className="flex flex-col overflow-y-auto overscroll-contain scroll-hidden shrink-0"
                    style={{ width: 220, borderRight: '1px solid var(--border)', background: 'var(--glass-bg)' }}
                >
                    <MiniCalendar
                        selected={diaAtivo}
                        onSelect={d => { setDiaAtivo(d); setSemana(startOfWeek(d)); }}
                        dotDates={dotDates}
                    />

                    {/* Entity selector */}
                    {entidades.length > 0 && (
                        <div style={{ borderTop: '1px solid var(--border)', padding: '12px 8px 8px' }}>
                            <p className="label px-2 mb-2">
                                {entidades[0].tipo === 'profissional' ? 'Profissionais' : 'Recursos'}
                            </p>
                            {temVisaoGeral && (
                                <button
                                    onClick={() => setEntidadeId(ALL_PROFESSIONALS_ID)}
                                    className="mb-0.5 flex w-full items-center gap-2 rounded-lg px-2 py-2 text-left transition-all"
                                    style={{
                                        background: entidadeId === ALL_PROFESSIONALS_ID ? 'var(--jade-light)' : 'transparent',
                                        color: entidadeId === ALL_PROFESSIONALS_ID ? 'var(--jade)' : 'var(--text-2)',
                                        fontSize: 13,
                                        fontWeight: entidadeId === ALL_PROFESSIONALS_ID ? 500 : 400,
                                    }}
                                >
                                    <span className="flex h-3 w-3 items-center justify-center">
                                        <span className="h-2 w-2 rounded-full bg-(--jade)" />
                                    </span>
                                    Visão geral
                                </button>
                            )}
                            {entidades.map(e => (
                                <button
                                    key={e.id}
                                    onClick={() => setEntidadeId(e.id)}
                                    className="mb-0.5 flex w-full items-center gap-2 rounded-lg px-2 py-2 text-left transition-all"
                                    style={{
                                        background: entidadeId === e.id ? 'var(--jade-light)' : 'transparent',
                                        color: entidadeId === e.id ? 'var(--jade)' : 'var(--text-2)',
                                        fontSize: 13,
                                        fontWeight: entidadeId === e.id ? 500 : 400,
                                    }}
                                >
                                    <span
                                        className="h-2 w-2 shrink-0 rounded-full"
                                        style={{ background: e.cor }}
                                    />
                                    {e.nome}
                                </button>
                            ))}
                        </div>
                    )}

                    {/* Legend */}
                    <div style={{ borderTop: '1px solid var(--border)', padding: '12px 10px 8px', marginTop: 'auto' }}>
                        <p className="label px-2 mb-2">Legenda</p>
                        {(tipoEntidade === 'profissional'
                            ? entidades.map(e => ({ accent: e.cor, label: e.nome }))
                            : [
                                { accent: 'var(--tone-green)', label: 'WhatsApp' },
                                { accent: 'var(--tone-blue)', label: 'Manual' },
                                { accent: '#6b7280', label: 'Concluído' },
                                { accent: 'var(--danger-text)', label: 'Cancelado' },
                            ]
                        ).map(l => (
                            <div key={l.label} className="flex items-center gap-2 px-2 py-0.5">
                                <span className="h-2.5 w-2.5 shrink-0 rounded-xs" style={{ background: l.accent, opacity: 0.85 }} />
                                <span style={{ fontSize: 11, color: 'var(--text-3)' }}>{l.label}</span>
                            </div>
                        ))}
                        <div className="mt-1 flex items-center gap-2 px-2 py-0.5">
                            <span className="h-2.5 w-2.5 shrink-0 rounded-xs" style={{ background: 'var(--tone-slate)', opacity: 0.85 }} />
                            <span style={{ fontSize: 11, color: 'var(--text-3)' }}>Bloqueado</span>
                        </div>
                    </div>
                </aside>

                {/* Main area */}
                <div className="flex min-h-0 flex-1 flex-col overflow-hidden">
                    {/* Toolbar */}
                    <div
                        className="flex shrink-0 items-center gap-3 px-5 py-3"
                        style={{ borderBottom: '1px solid var(--border)' }}
                    >
                        <button
                            type="button"
                            onClick={anteriorDesktop}
                            aria-label={visaoDesktop === 'dia' ? 'Dia anterior' : 'Semana anterior'}
                            className="flex h-10 w-10 items-center justify-center rounded-lg transition-colors hover:bg-(--bg-surface-2)"
                            style={{ color: 'var(--text-3)' }}
                        >
                            <svg width={13} height={13} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round">
                                <path d="M15 18l-6-6 6-6" />
                            </svg>
                        </button>

                        <button
                            onClick={goToday}
                            className="rounded-lg px-3 py-1.5 text-xs font-medium transition-colors hover:bg-(--bg-surface-2)"
                            style={{ border: '1px solid var(--border-strong)', color: 'var(--text-2)' }}
                        >
                            Hoje
                        </button>

                        <button
                            type="button"
                            onClick={proximoDesktop}
                            aria-label={visaoDesktop === 'dia' ? 'Próximo dia' : 'Próxima semana'}
                            className="flex h-10 w-10 items-center justify-center rounded-lg transition-colors hover:bg-(--bg-surface-2)"
                            style={{ color: 'var(--text-3)' }}
                        >
                            <svg width={13} height={13} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round">
                                <path d="M9 18l6-6-6-6" />
                            </svg>
                        </button>

                        <span className="whitespace-nowrap text-sm font-medium" style={{ color: 'var(--text-2)' }}>
                            {fmtRange()}
                        </span>

                        <div className="ml-2 flex rounded-lg p-0.5" style={{ border: '1px solid var(--border-strong)' }} role="group" aria-label="Visualização">
                            {(['dia', 'semana'] as const).map(visao => (
                                <button
                                    key={visao}
                                    type="button"
                                    onClick={() => escolherVisao(visao)}
                                    aria-pressed={visaoDesktop === visao}
                                    className="rounded-md px-3 py-1 text-xs font-medium transition-colors"
                                    style={visaoDesktop === visao
                                        ? { background: 'var(--bg-surface-2)', color: 'var(--text-1)' }
                                        : { color: 'var(--text-3)' }}
                                >
                                    {visao === 'dia' ? 'Dia' : 'Semana'}
                                </button>
                            ))}
                        </div>

                        <div className="flex-1" />

                        {loading && (
                            <svg className="h-4 w-4 animate-spin" fill="none" viewBox="0 0 24 24" style={{ color: 'var(--text-3)' }}>
                                <circle className="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" strokeWidth="4" />
                                <path className="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" />
                            </svg>
                        )}

                        {entidades.length > 0 && (
                            <>
                                <Link
                                    href={route(usaRecursos ? 'tenant.recursos.index' : 'tenant.profissionais.index')}
                                    className="btn-secondary whitespace-nowrap text-sm"
                                >
                                    Configurar horários
                                </Link>
                                <button
                                    onClick={() => abrirBloqueio(toISO(diaAtivo), horaInicialReserva())}
                                    className="btn-secondary whitespace-nowrap text-sm"
                                >
                                    <svg width={12} height={12} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
                                        <rect x="5" y="10" width="14" height="10" rx="2" /><path d="M8 10V7a4 4 0 0 1 8 0v3" />
                                    </svg>
                                    Bloquear
                                </button>

                                <button
                                    onClick={() => setModalNova({ data: toISO(diaAtivo), hora: horaInicialReserva() })}
                                    className="btn-primary whitespace-nowrap text-sm"
                                >
                                    <svg width={12} height={12} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round">
                                        <path d="M12 5v14M5 12h14" />
                                    </svg>
                                    {usaRecursos ? 'Nova reserva' : 'Novo agendamento'}
                                </button>
                            </>
                        )}
                    </div>

                    {/* Week grid or empty state */}
                    {entidades.length === 0 ? (
                        <div className="flex flex-1 flex-col items-center justify-center gap-2">
                            <p className="font-medium text-primary">
                                {usaRecursos ? 'Nenhuma quadra cadastrada' : 'Nenhum profissional cadastrado'}
                            </p>
                            <p className="text-sm" style={{ color: 'var(--text-3)' }}>
                                {usaRecursos
                                    ? 'Cadastre a primeira quadra e os horários disponíveis para começar.'
                                    : 'Cadastre quem atende e os horários disponíveis.'}
                            </p>
                            <Link href={route(usaRecursos ? 'tenant.recursos.index' : 'tenant.profissionais.index')} className="btn-primary mt-2 min-h-11">
                                {usaRecursos ? 'Cadastrar primeira quadra' : 'Criar primeiro profissional'}
                            </Link>
                        </div>
                    ) : visaoDesktop === 'dia' ? (
                        <DayByProfessionalGrid
                            dia={diaAtivo}
                            colunas={entidadeId === ALL_PROFESSIONALS_ID ? entidades : entidades.filter(e => e.id === entidadeId)}
                            agendamentos={agendamentos}
                            filtrarPorProfissional={tipoEntidade === 'profissional'}
                            onSlotClick={(data, hora, colunaId) => setModalNova({
                                data,
                                hora,
                                profissionalId: tipoEntidade === 'profissional' ? colunaId : undefined,
                            })}
                            onDetalhe={abrirDetalhe}
                        />
                    ) : (
                        <WeekGrid
                            dias={dias}
                            agendamentos={agendamentos}
                            loading={false}
                            onSlotClick={(data, hora) => setModalNova({ data, hora })}
                            onDetalhe={abrirDetalhe}
                        />
                    )}
                </div>
            </div>

            {/* ── Detail modal ── */}
            {detalhe && (
                <DetalheModal
                    detalhe={detalhe}
                    onClose={() => setDetalhe(null)}
                    onConcluir={concluir}
                    onMarcarFalta={marcarFalta}
                    onCancelar={cancelar}
                    onSalvar={salvarEdicao}
                />
            )}

            {detalheBloqueio && (
                <Modal show maxWidth="sm" onClose={() => setDetalheBloqueio(null)}>
                    <div className="p-6">
                        <div className="mb-4 flex items-start justify-between">
                            <div>
                                <p className="label mb-1">Horário bloqueado</p>
                                <h3 className="text-xl font-semibold text-primary font-titulo">
                                    {detalheBloqueio.title}
                                </h3>
                            </div>
                            <button type="button" onClick={() => setDetalheBloqueio(null)} aria-label="Fechar detalhes do bloqueio" className="flex h-10 w-10 items-center justify-center rounded-full hover:bg-(--bg-surface-2)" style={{ color: 'var(--text-3)' }}>
                                <svg width={14} height={14} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5"><path d="M18 6L6 18M6 6l12 12" /></svg>
                            </button>
                        </div>
                        <div className="rounded-xl px-4 py-3 text-sm" style={{ background: 'var(--bg-surface-2)', color: 'var(--text-2)' }}>
                            <p>{new Date(detalheBloqueio.start).toLocaleDateString('pt-BR', { weekday: 'long', day: '2-digit', month: 'long', timeZone: 'America/Sao_Paulo' })}</p>
                            <p className="mt-1 font-medium">{fmtHora(detalheBloqueio.start)} – {fmtHora(detalheBloqueio.end)}</p>
                            {detalheBloqueio.profissional_nome && <p className="mt-1 text-xs" style={{ color: 'var(--text-3)' }}>{detalheBloqueio.profissional_nome}</p>}
                        </div>
                        <div className="mt-5 flex gap-2">
                            <button onClick={() => setDetalheBloqueio(null)} className="btn-secondary flex-1 justify-center">Fechar</button>
                            <button onClick={() => removerBloqueio(detalheBloqueio.id)} className="flex-1 justify-center rounded-lg px-4 py-2 text-sm font-medium" style={{ background: 'rgba(239,68,68,0.12)', color: 'var(--danger-text)' }}>
                                Remover bloqueio
                            </button>
                        </div>
                    </div>
                </Modal>
            )}

            {modalBloqueio && (
                <Modal show maxWidth="sm" onClose={() => setModalBloqueio(null)}>
                    <div>
                        <div className="p-6">
                            <div className="mb-4 flex items-start justify-between">
                                <div>
                                    <p className="label mb-1">Indisponibilidade</p>
                                    <h3 className="text-xl font-semibold text-primary font-titulo">Bloquear horário</h3>
                                </div>
                                <button type="button" onClick={() => setModalBloqueio(null)} aria-label="Fechar bloqueio de horário" className="flex h-10 w-10 items-center justify-center rounded-full hover:bg-(--bg-surface-2)" style={{ color: 'var(--text-3)' }}>
                                    <svg width={14} height={14} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5"><path d="M18 6L6 18M6 6l12 12" /></svg>
                                </button>
                            </div>
                            <div className="space-y-3">
                                <p className="rounded-xl px-3 py-2 text-sm" style={{ background: 'var(--bg-surface-2)', color: 'var(--text-2)' }}>
                                    {new Date(modalBloqueio.data + 'T12:00:00').toLocaleDateString('pt-BR', { weekday: 'long', day: '2-digit', month: 'long' })}
                                </p>
                                <div>
                                    <label className="label mb-1" htmlFor="bloqueio-entidade">{tipoEntidade === 'recurso' ? 'Recurso' : 'Profissional'}</label>
                                    <select id="bloqueio-entidade" value={bloqueioEntidadeId} onChange={e => setBloqueioEntidadeId(Number(e.target.value))} className="input">
                                        {entidades.map(entidade => <option key={`${entidade.tipo}-${entidade.id}`} value={entidade.id}>{entidade.nome}</option>)}
                                    </select>
                                </div>
                                <div className="grid grid-cols-2 gap-3">
                                    <div>
                                        <label className="label mb-1" htmlFor="bloqueio-inicio">Início</label>
                                        <input
                                            id="bloqueio-inicio"
                                            type="time"
                                            value={modalBloqueio.hora}
                                            onChange={e => setModalBloqueio(current => current ? { ...current, hora: e.target.value } : current)}
                                            className="input"
                                        />
                                    </div>
                                    <div>
                                        <label className="label mb-1" htmlFor="bloqueio-fim">Término</label>
                                        <input id="bloqueio-fim" type="time" value={bloqueioForm.fim} onChange={e => setBloqueioForm(form => ({ ...form, fim: e.target.value }))} className="input" />
                                    </div>
                                </div>
                                <div>
                                    <label className="label mb-1" htmlFor="bloqueio-motivo">Motivo</label>
                                    <input id="bloqueio-motivo" value={bloqueioForm.motivo} onChange={e => setBloqueioForm(form => ({ ...form, motivo: e.target.value }))} maxLength={120} className="input" placeholder="Ex.: almoço, reunião ou folga" />
                                </div>
                            </div>
                            {erroBloqueio && <p className="mt-3 rounded-lg px-3 py-2 text-sm" style={{ background: 'rgba(239,68,68,0.1)', color: 'var(--danger-text)' }}>{erroBloqueio}</p>}
                            <div className="mt-5 flex gap-2">
                                <button onClick={() => setModalBloqueio(null)} className="btn-secondary flex-1 justify-center">Cancelar</button>
                                <button onClick={criarBloqueio} disabled={salvando || !bloqueioEntidadeId} className="btn-primary flex-1 justify-center">{salvando ? 'Salvando…' : 'Bloquear'}</button>
                            </div>
                        </div>
                    </div>
                </Modal>
            )}

            {/* ── New booking modal ── */}
            {modalNova && (
                <Modal show maxWidth="sm" onClose={() => { setModalNova(null); setErroReserva(null); }}>
                    <div>
                        <div className="p-6">
                            <div className="mb-1 flex items-start justify-between">
                                <h3
                                    className="text-xl font-semibold text-primary font-titulo"
                                >
                                    {usaRecursos ? 'Nova reserva' : 'Novo agendamento'}
                                </h3>
                                <button
                                    type="button"
                                    onClick={() => setModalNova(null)}
                                    aria-label="Fechar novo agendamento"
                                    className="flex h-7 w-7 items-center justify-center rounded-full transition-colors hover:bg-(--bg-surface-2)"
                                    style={{ color: 'var(--text-3)' }}
                                >
                                    <svg width={14} height={14} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round">
                                        <path d="M18 6L6 18M6 6l12 12" />
                                    </svg>
                                </button>
                            </div>
                            <p className="mb-4 text-sm" style={{ color: 'var(--text-3)' }}>
                                {new Date(modalNova.data + 'T12:00:00').toLocaleDateString('pt-BR', {
                                    weekday: 'long', day: '2-digit', month: 'long',
                                })} às {modalNova.hora}
                            </p>

                            <div className="space-y-3">
                                {tipoEntidade === 'profissional' && (
                                    <div>
                                        <label className="label mb-1" htmlFor="novo-agendamento-profissional">Profissional</label>
                                        <select
                                            id="novo-agendamento-profissional"
                                            value={novoProfissionalId}
                                            onChange={e => atualizarProfissional(Number(e.target.value))}
                                            className="input"
                                        >
                                            {profissionais.map(profissional => (
                                                <option key={profissional.id} value={profissional.id}>
                                                    {profissional.nome}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                )}
                                {servicosDisponiveis.length > 0 ? (
                                    <div>
                                        <label className="label mb-1" htmlFor="novo-agendamento-servico">Serviço</label>
                                        <select
                                            id="novo-agendamento-servico"
                                            value={novaForm.servicoId}
                                            onChange={e => atualizarServico(Number(e.target.value))}
                                            className="input"
                                        >
                                            {servicosDisponiveis.map(servico => (
                                                <option key={servico.id} value={servico.id}>
                                                    {servico.nome} — {descricaoServico(servico, novoProfissionalId)}
                                                </option>
                                            ))}
                                        </select>
                                        <ServicosCombo
                                            idPrefix="novo-agendamento"
                                            principalId={novaForm.servicoId || null}
                                            extras={novaForm.extras}
                                            onChange={atualizarExtras}
                                            opcoes={servicosDisponiveis}
                                            todos={servicos}
                                            profissionalId={novoProfissionalId}
                                        />
                                        <p className="mt-1 text-xs" style={{ color: 'var(--text-3)' }}>
                                            O término é calculado pela duração dos serviços.
                                        </p>
                                    </div>
                                ) : (
                                    <div className="rounded-xl px-3 py-2.5 text-xs" style={{ background: 'var(--bg-surface-2)', color: 'var(--text-3)', border: '1px solid var(--border)' }}>
                                        Nenhum serviço disponível para este profissional. A reserva será criada sem serviço, com 30 minutos.
                                    </div>
                                )}
                                {agenda.modo === 'combinada' && servicos.find(servico => servico.id === novaForm.servicoId)?.requer_recurso && (
                                    <div>
                                        <label className="label mb-1" htmlFor="novo-agendamento-recurso">{agenda.recurso}</label>
                                        <select
                                            id="novo-agendamento-recurso"
                                            value={novoRecursoId}
                                            onChange={e => setNovoRecursoId(Number(e.target.value))}
                                            className="input"
                                        >
                                            {recursos.map(recurso => <option key={recurso.id} value={recurso.id}>{recurso.nome}</option>)}
                                        </select>
                                    </div>
                                )}
                                <div className="relative">
                                    <label className="label mb-1" htmlFor="novo-agendamento-cliente">Cliente</label>
                                    <div className="relative">
                                        <input
                                            id="novo-agendamento-cliente"
                                            autoFocus
                                            value={novaForm.nome}
                                            onChange={event => {
                                                const nome = event.target.value;
                                                setNovaForm(form => ({ ...form, nome }));
                                                pesquisarCliente(nome);
                                            }}
                                            className="input pr-9"
                                            placeholder="Digite o nome para buscar"
                                            autoComplete="off"
                                        />
                                        {buscandoCliente && (
                                            <svg className="absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 animate-spin" viewBox="0 0 24 24" fill="none" style={{ color: 'var(--text-3)' }} aria-label="Buscando cliente">
                                                <circle cx="12" cy="12" r="9" stroke="currentColor" strokeWidth="3" opacity=".25" />
                                                <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" strokeWidth="3" strokeLinecap="round" />
                                            </svg>
                                        )}
                                    </div>
                                    {clientesEncontrados.length > 0 && (
                                        <div className="glass-pop absolute z-20 mt-1 max-h-52 w-full overflow-y-auto rounded-xl p-1 shadow-2xl" style={{ border: '1px solid var(--border-strong)' }}>
                                            {clientesEncontrados.map(cliente => (
                                                <button
                                                    key={cliente.id}
                                                    type="button"
                                                    onClick={() => selecionarCliente(cliente)}
                                                    className="flex w-full items-center justify-between gap-3 rounded-lg px-3 py-2.5 text-left transition-colors hover:bg-(--bg-surface-2)"
                                                >
                                                    <span className="min-w-0">
                                                        <span className="block truncate text-sm font-medium text-primary">{cliente.nome}</span>
                                                        <span className="block text-xs" style={{ color: 'var(--text-3)' }}>{cliente.telefone}</span>
                                                    </span>
                                                    <span className="shrink-0 text-[10px]" style={{ color: 'var(--text-3)' }}>
                                                        {cliente.agendamentos_count} ag.
                                                    </span>
                                                </button>
                                            ))}
                                        </div>
                                    )}
                                    {clienteSelecionadoId && (
                                        <p className="mt-1 text-xs" style={{ color: 'var(--jade)' }}>
                                            Cliente existente selecionado. Nome e telefone foram preenchidos automaticamente.
                                        </p>
                                    )}
                                </div>
                                <div>
                                    <label className="label mb-1" htmlFor="novo-agendamento-telefone">Telefone</label>
                                    <input
                                        id="novo-agendamento-telefone"
                                        value={novaForm.tel}
                                        onChange={event => {
                                            const tel = normalizePhone(event.target.value);
                                            setNovaForm(form => ({ ...form, tel }));
                                            pesquisarCliente(tel);
                                        }}
                                        className="input"
                                        inputMode="tel"
                                        autoComplete="tel"
                                        maxLength={13}
                                        aria-invalid={Boolean(novaForm.tel) && !telefoneValido}
                                        placeholder="54999999999"
                                    />
                                    {novaForm.tel && !telefoneValido && (
                                        <p className="mt-1 text-xs" style={{ color: 'var(--danger-text)' }}>
                                            Informe o telefone com DDD, por exemplo: 54999999999.
                                        </p>
                                    )}
                                </div>
                                <div>
                                    <label className="label mb-1" htmlFor="novo-agendamento-fim">Horário de término</label>
                                    <input
                                        id="novo-agendamento-fim"
                                        type="time"
                                        value={novaForm.fim}
                                        onChange={e => setNovaForm(f => ({ ...f, fim: e.target.value }))}
                                        className="input"
                                    />
                                </div>
                                <RepeticaoCampos
                                    repetir={novaForm.repetir}
                                    repeticoes={novaForm.repeticoes}
                                    onChange={(repetir, repeticoes) => setNovaForm(f => ({ ...f, repetir, repeticoes }))}
                                />
                                <div>
                                    <label className="label mb-1" htmlFor="novo-agendamento-observacoes">Observações</label>
                                    <textarea
                                        id="novo-agendamento-observacoes"
                                        value={novaForm.obs}
                                        onChange={e => setNovaForm(f => ({ ...f, obs: e.target.value }))}
                                        rows={2}
                                        className="input"
                                    />
                                </div>
                            </div>

                            {erroReserva && (
                                <p className="mt-3 rounded-lg px-3 py-2 text-sm" style={{ background: 'rgba(239,68,68,0.1)', color: 'var(--danger-text)' }}>
                                    {erroReserva}
                                </p>
                            )}

                            <div className="mt-4 flex gap-2">
                                <button
                                    onClick={() => { setModalNova(null); setErroReserva(null); }}
                                    className="btn-secondary flex-1 justify-center"
                                >
                                    Cancelar
                                </button>
                                <button
                                    onClick={criarReserva}
                                    disabled={salvando || !novaForm.nome || !telefoneValido || (tipoEntidade === 'profissional' && !novoProfissionalId) || (servicosDisponiveis.length > 0 && !novaForm.servicoId)}
                                    className="btn-primary flex-1 justify-center"
                                >
                                    {salvando ? 'Salvando…' : 'Confirmar'}
                                </button>
                            </div>
                        </div>
                    </div>
                </Modal>
            )}
            </div>
        </AppLayout>
        </FaixaContext.Provider>
    );
}
