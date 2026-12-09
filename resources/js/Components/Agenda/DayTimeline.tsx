import { corDaEquipe } from '@/lib/coresEquipe';
import { iniciais } from '@/lib/iniciais';
import { AgendamentoCalendario, HorarioLivre } from './tipos';
import { fmtHora, getDateSP, getMinutosSP, paraHora, professionalColor, slotColor, toISO } from './utils';

// ─── Day Timeline (mobile) ────────────────────────────────────────────────────

export function DayTimeline({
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
                        data-evento-agenda={a.tipo}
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
