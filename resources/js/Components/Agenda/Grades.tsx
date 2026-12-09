import { useState, useEffect, useContext, useRef } from 'react';
import { AgendamentoCalendario, ColunaDia } from './tipos';
import { FaixaContext, PX_PER_HOUR, alturaDaFaixa, eventLane, eventPosition, fmtHora, getDateSP, getMinutosSP, horasDaFaixa, professionalColor, rolagemInicial, slotColor, toISO } from './utils';

// ─── Now Indicator ────────────────────────────────────────────────────────────

export function NowIndicator() {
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

export function EventBlock({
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
            data-evento-agenda={event.tipo}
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

export function WeekGrid({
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

export function DayByProfessionalGrid({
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
