export interface ResumoAvaliacoes {
    media: number | null;
    total: number;
    pedidas: number;
    distribuicao: Record<string, number>;
    por_profissional: { nome: string; media: number; total: number }[];
}

const fmt = (n: number) => n.toLocaleString('pt-BR', { minimumFractionDigits: 1, maximumFractionDigits: 1 });

/** Notas que os clientes deram pelo WhatsApp depois do atendimento. */
export default function AvaliacoesResumo({ resumo, ativo }: { resumo: ResumoAvaliacoes; ativo: boolean }) {
    const maior = Math.max(1, ...Object.values(resumo.distribuicao));
    const taxa = resumo.pedidas > 0 ? Math.round((resumo.total / resumo.pedidas) * 100) : null;

    return (
        <div className="card p-4 sm:p-5">
            <div className="mb-4 flex items-start justify-between gap-3">
                <div>
                    <p className="text-sm font-semibold text-primary">Avaliações dos clientes</p>
                    <p className="mt-1 text-xs" style={{ color: 'var(--text-3)' }}>
                        {resumo.total > 0
                            ? `${resumo.total} ${resumo.total === 1 ? 'nota' : 'notas'}${taxa !== null ? ` · ${taxa}% responderam` : ''}`
                            : ativo
                                ? 'As notas aparecem aqui quando os clientes responderem.'
                                : 'Ligue "Pedir nota depois do atendimento" em Atendimento automático.'}
                    </p>
                </div>
                {resumo.media !== null && (
                    <p className="font-titulo text-3xl tabular-nums text-primary" aria-label={`Média ${fmt(resumo.media)} de 5`}>
                        {fmt(resumo.media)}<span className="text-base" style={{ color: 'var(--text-3)' }}> / 5</span>
                    </p>
                )}
            </div>

            {resumo.total > 0 && (
                <div className="grid gap-5 lg:grid-cols-2">
                    <ul className="space-y-1.5" aria-label="Distribuição das notas">
                        {[5, 4, 3, 2, 1].map(nota => {
                            const qtd = resumo.distribuicao[nota] ?? 0;
                            return (
                                <li key={nota} className="flex items-center gap-2 text-xs tabular-nums" style={{ color: 'var(--text-2)' }}>
                                    <span className="w-6 shrink-0">{nota}★</span>
                                    <span className="h-2 flex-1 overflow-hidden rounded-full" style={{ background: 'var(--bg-surface-2)' }}>
                                        <span className="block h-full rounded-full" style={{ width: `${(qtd / maior) * 100}%`, background: nota >= 4 ? 'var(--accent)' : nota === 3 ? 'var(--amber-text)' : 'var(--danger-text)' }} />
                                    </span>
                                    <span className="w-8 shrink-0 text-right">{qtd}</span>
                                </li>
                            );
                        })}
                    </ul>

                    {resumo.por_profissional.length > 0 && (
                        <ul className="space-y-2" aria-label="Média por profissional">
                            {resumo.por_profissional.map(p => (
                                <li key={p.nome} className="flex items-center justify-between gap-3 text-sm">
                                    <span className="truncate" style={{ color: 'var(--text-2)' }}>{p.nome}</span>
                                    <span className="shrink-0 tabular-nums text-primary">
                                        {fmt(p.media)} <span className="text-xs" style={{ color: 'var(--text-3)' }}>({p.total})</span>
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            )}
        </div>
    );
}
