import { ALL_PROFESSIONALS_ID, addDays, fmtDiaLongo } from './utils';
import { BotaoSeta, IconeCadeado } from './Controles';
import { MiniCalendar } from './MiniCalendar';
import { EntidadeAgenda } from './tipos';

interface Props {
    dia: Date;
    onDia: (dia: Date) => void;
    calendarioAberto: boolean;
    onCalendario: () => void;
    /** Dias com algo marcado (bolinha no calendário). */
    diasMarcados: Set<string>;
    entidades: EntidadeAgenda[];
    entidadeId: number;
    onEntidade: (id: number) => void;
    /** Mostra o botão "Todos" antes dos nomes. */
    temVisaoGeral: boolean;
    onBloquear: () => void;
}

/**
 * Topo da agenda no celular, fixo ao rolar: ‹ dia ›, cadeado de bloqueio,
 * calendário que abre ao tocar na data e os filtros por pessoa/espaço.
 */
export function CabecalhoCelular({ dia, onDia, calendarioAberto, onCalendario, diasMarcados, entidades, entidadeId, onEntidade, temVisaoGeral, onBloquear }: Props) {
    return (
        <div className="glass-bar sticky top-14 z-[5] shrink-0 border-b border-(--border)">
            <div className="flex items-center gap-2 px-4 py-3">
                <BotaoSeta direcao="anterior" rotulo="Dia anterior" onClick={() => onDia(addDays(dia, -1))} />
                <button
                    type="button"
                    onClick={onCalendario}
                    aria-expanded={calendarioAberto}
                    className="flex min-h-10 min-w-0 flex-1 items-center justify-center gap-2 rounded-lg px-2 text-center text-[13px] font-semibold text-primary hover:bg-(--bg-surface-2)"
                >
                    <svg width={14} height={14} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden>
                        <rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 11h18"/>
                    </svg>
                    <span className="truncate">{fmtDiaLongo(dia)}</span>
                </button>
                <BotaoSeta direcao="proximo" rotulo="Próximo dia" onClick={() => onDia(addDays(dia, 1))} />
                {entidades.length > 0 && (
                    <button
                        type="button"
                        onClick={onBloquear}
                        aria-label="Bloquear horário"
                        title="Bloquear horário"
                        className="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border border-(--border) text-(--text-2) transition-colors hover:bg-(--bg-surface-2)"
                    >
                        <IconeCadeado tamanho={15} />
                    </button>
                )}
            </div>

            {calendarioAberto && (
                <div className="border-t border-(--border)">
                    <MiniCalendar selected={dia} onSelect={onDia} dotDates={diasMarcados} />
                </div>
            )}

            {entidades.length > 1 && (
                <div className="flex gap-2 overflow-x-auto scroll-hidden px-4 pb-3">
                    {temVisaoGeral && (
                        <Pilula ativa={entidadeId === ALL_PROFESSIONALS_ID} onClick={() => onEntidade(ALL_PROFESSIONALS_ID)}>
                            Todos
                        </Pilula>
                    )}
                    {entidades.map(e => (
                        <Pilula key={e.id} ativa={entidadeId === e.id} onClick={() => onEntidade(e.id)}>
                            <span className="mr-1.5 h-2 w-2 rounded-full" style={{ background: e.cor }} />
                            {e.nome}
                        </Pilula>
                    ))}
                </div>
            )}
        </div>
    );
}

function Pilula({ ativa, onClick, children }: { ativa: boolean; onClick: () => void; children: React.ReactNode }) {
    return (
        <button
            onClick={onClick}
            className={`flex min-h-10 shrink-0 items-center rounded-full px-3 py-1.5 text-xs font-medium transition-all ${
                ativa ? 'bg-(--jade) text-(--accent-contrast)' : 'bg-(--bg-surface-2) text-(--text-2)'
            }`}
        >
            {children}
        </button>
    );
}
