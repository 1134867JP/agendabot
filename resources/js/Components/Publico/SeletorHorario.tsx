import { useEffect } from 'react';
import { DiaDisponivel } from '@/types/publico';

interface Props {
    dias: DiaDisponivel[] | null;
    carregando: boolean;
    data: string | null;
    hora: string | null;
    onData: (data: string) => void;
    onHora: (hora: string) => void;
}

/** Escolha do dia (faixa rolável) e do horário livre (grade de botões grandes). */
export default function SeletorHorario({ dias, carregando, data, hora, onData, onHora }: Props) {
    const comVaga = (dias ?? []).filter(d => d.horarios.length > 0);
    const diaAtual = (dias ?? []).find(d => d.data === data) ?? null;

    // Primeiro dia com horário já vem marcado: um toque a menos no celular.
    useEffect(() => {
        if (!data && comVaga.length > 0) onData(comVaga[0].data);
    }, [dias]); // eslint-disable-line react-hooks/exhaustive-deps

    if (carregando || dias === null) {
        return (
            <div className="space-y-3" aria-busy="true">
                <div className="flex gap-2 overflow-hidden">
                    {Array.from({ length: 5 }).map((_, i) => (
                        <div key={i} className="ui-skeleton h-[76px] w-16 shrink-0 rounded-xl" />
                    ))}
                </div>
                <div className="grid grid-cols-4 gap-2">
                    {Array.from({ length: 8 }).map((_, i) => <div key={i} className="ui-skeleton h-12 rounded-xl" />)}
                </div>
                <p className="text-sm" style={{ color: 'var(--text-3)' }}>Buscando horários livres…</p>
            </div>
        );
    }

    if (comVaga.length === 0) {
        return (
            <div className="rounded-xl border p-4 text-sm" style={{ borderColor: 'var(--border-strong)', color: 'var(--text-2)' }}>
                Não há horários livres nos próximos dias para essa escolha. Tente outro profissional ou fale com o estabelecimento.
            </div>
        );
    }

    return (
        <div className="space-y-4">
            <div className="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1 scroll-hidden" role="listbox" aria-label="Dia">
                {dias.map(d => {
                    const ativo = d.data === data;
                    const vazio = d.horarios.length === 0;
                    return (
                        <button
                            key={d.data}
                            type="button"
                            role="option"
                            aria-selected={ativo}
                            disabled={vazio}
                            onClick={() => onData(d.data)}
                            className="flex h-[76px] w-16 shrink-0 flex-col items-center justify-center rounded-xl border text-center transition disabled:cursor-not-allowed disabled:opacity-40"
                            style={{
                                background: ativo ? 'var(--accent)' : 'var(--bg-surface)',
                                borderColor: ativo ? 'var(--accent)' : 'var(--border-strong)',
                                color: ativo ? 'var(--accent-contrast)' : 'var(--text-1)',
                            }}
                        >
                            <span className="text-[11px] font-medium uppercase tracking-wide opacity-80">{d.rotulo ?? d.semana}</span>
                            <span className="text-xl leading-tight font-semibold">{d.dia}</span>
                            <span className="text-[11px] opacity-80">{d.mes}</span>
                        </button>
                    );
                })}
            </div>

            {diaAtual && diaAtual.horarios.length > 0 && (
                <div>
                    <p className="mb-2 text-sm font-medium" style={{ color: 'var(--text-2)' }}>Horários livres</p>
                    <div className="grid grid-cols-4 gap-2" role="listbox" aria-label="Horário">
                        {diaAtual.horarios.map(h => {
                            const ativo = h === hora;
                            return (
                                <button
                                    key={h}
                                    type="button"
                                    role="option"
                                    aria-selected={ativo}
                                    onClick={() => onHora(h)}
                                    className="h-12 rounded-xl border text-base font-semibold tabular-nums transition"
                                    style={{
                                        background: ativo ? 'var(--accent)' : 'var(--bg-surface)',
                                        borderColor: ativo ? 'var(--accent)' : 'var(--border-strong)',
                                        color: ativo ? 'var(--accent-contrast)' : 'var(--text-1)',
                                    }}
                                >
                                    {h}
                                </button>
                            );
                        })}
                    </div>
                </div>
            )}
        </div>
    );
}
