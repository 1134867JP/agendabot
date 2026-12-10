import { ALL_PROFESSIONALS_ID } from './utils';
import { MiniCalendar } from './MiniCalendar';
import { EntidadeAgenda } from './tipos';

interface Props {
    dia: Date;
    onDia: (dia: Date) => void;
    diasMarcados: Set<string>;
    entidades: EntidadeAgenda[];
    entidadeId: number;
    onEntidade: (id: number) => void;
    temVisaoGeral: boolean;
    tipoEntidade: 'profissional' | 'recurso';
}

/** Cores da legenda quando a agenda é por recurso (quadra, sala…). */
const LEGENDA_RECURSO = [
    { cor: 'var(--tone-green)', nome: 'WhatsApp' },
    { cor: 'var(--tone-blue)', nome: 'Manual' },
    { cor: '#6b7280', nome: 'Concluído' },
    { cor: 'var(--danger-text)', nome: 'Cancelado' },
];

/** Coluna da esquerda no computador: calendário, quem atende e legenda. */
export function PainelLateral({ dia, onDia, diasMarcados, entidades, entidadeId, onEntidade, temVisaoGeral, tipoEntidade }: Props) {
    const legenda = tipoEntidade === 'profissional'
        ? entidades.map(e => ({ cor: e.cor, nome: e.nome }))
        : LEGENDA_RECURSO;

    return (
        <aside className="flex w-[220px] shrink-0 flex-col overflow-y-auto overscroll-contain scroll-hidden border-r border-(--border) bg-(--glass-bg)">
            <MiniCalendar selected={dia} onSelect={onDia} dotDates={diasMarcados} />

            {entidades.length > 0 && (
                <div className="border-t border-(--border) px-2 pt-3 pb-2">
                    <p className="label px-2 mb-2">
                        {entidades[0].tipo === 'profissional' ? 'Profissionais' : 'Recursos'}
                    </p>
                    {temVisaoGeral && (
                        <ItemEntidade ativo={entidadeId === ALL_PROFESSIONALS_ID} onClick={() => onEntidade(ALL_PROFESSIONALS_ID)}>
                            <span className="flex h-3 w-3 items-center justify-center">
                                <span className="h-2 w-2 rounded-full bg-(--jade)" />
                            </span>
                            Visão geral
                        </ItemEntidade>
                    )}
                    {entidades.map(e => (
                        <ItemEntidade key={e.id} ativo={entidadeId === e.id} onClick={() => onEntidade(e.id)}>
                            <span className="h-2 w-2 shrink-0 rounded-full" style={{ background: e.cor }} />
                            {e.nome}
                        </ItemEntidade>
                    ))}
                </div>
            )}

            <div className="mt-auto border-t border-(--border) px-2.5 pt-3 pb-2">
                <p className="label px-2 mb-2">Legenda</p>
                {legenda.map(l => <ItemLegenda key={l.nome} cor={l.cor} nome={l.nome} />)}
                <ItemLegenda cor="var(--tone-slate)" nome="Bloqueado" className="mt-1" />
            </div>
        </aside>
    );
}

function ItemEntidade({ ativo, onClick, children }: { ativo: boolean; onClick: () => void; children: React.ReactNode }) {
    return (
        <button
            onClick={onClick}
            className={`mb-0.5 flex w-full items-center gap-2 rounded-lg px-2 py-2 text-left text-[13px] transition-all ${
                ativo ? 'bg-(--jade-light) font-medium text-(--jade)' : 'font-normal text-(--text-2)'
            }`}
        >
            {children}
        </button>
    );
}

function ItemLegenda({ cor, nome, className = '' }: { cor: string; nome: string; className?: string }) {
    return (
        <div className={`flex items-center gap-2 px-2 py-0.5 ${className}`}>
            <span className="h-2.5 w-2.5 shrink-0 rounded-xs opacity-85" style={{ background: cor }} />
            <span className="text-[11px] text-(--text-3)">{nome}</span>
        </div>
    );
}
