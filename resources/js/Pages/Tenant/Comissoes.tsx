import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import { PageProps } from '@/types';

interface Linha {
    profissional_id: number;
    nome: string;
    comissao_percentual: number | null;
    atendimentos: number;
    faturamento: number;
    comissao: number | null;
    ticket_medio: number | null;
    faltas: number;
    cancelados: number;
}

interface Props extends PageProps {
    relatorio: {
        linhas: Linha[];
        totais: { atendimentos: number; faturamento: number; comissao: number; faltas: number; cancelados: number };
    };
    filtros: { de: string; ate: string };
    podeEditar: boolean;
}

const brl = (n: number) => n.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
const iso = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;

function periodos(): { rotulo: string; de: string; ate: string }[] {
    const hoje = new Date();
    const inicioMes = new Date(hoje.getFullYear(), hoje.getMonth(), 1);
    const inicioAnterior = new Date(hoje.getFullYear(), hoje.getMonth() - 1, 1);
    const fimAnterior = new Date(hoje.getFullYear(), hoje.getMonth(), 0);
    const seteDias = new Date(hoje);
    seteDias.setDate(hoje.getDate() - 6);
    return [
        { rotulo: 'Este mês', de: iso(inicioMes), ate: iso(hoje) },
        { rotulo: 'Mês passado', de: iso(inicioAnterior), ate: iso(fimAnterior) },
        { rotulo: 'Últimos 7 dias', de: iso(seteDias), ate: iso(hoje) },
    ];
}

export default function Comissoes({ relatorio, filtros, podeEditar }: Props) {
    const [de, setDe] = useState(filtros.de);
    const [ate, setAte] = useState(filtros.ate);
    const filtrar = (novoDe: string, novoAte: string) => {
        setDe(novoDe);
        setAte(novoAte);
        router.get(route('tenant.comissoes.index'), { de: novoDe, ate: novoAte }, { preserveState: true, preserveScroll: true });
    };
    const semPercentual = relatorio.linhas.some(l => l.comissao_percentual === null && l.atendimentos > 0);
    const { totais } = relatorio;

    return (
        <AppLayout title="Comissões" subtitle={podeEditar ? 'Fechamento por profissional no período' : 'Seus atendimentos e sua comissão no período'}>
            <Head title="Comissões" />

            <div className="space-y-5">
                <div className="card flex flex-col gap-3 p-4 sm:p-5 lg:flex-row lg:items-end lg:justify-between">
                    <div className="flex flex-wrap gap-2" role="group" aria-label="Períodos prontos">
                        {periodos().map(p => {
                            const ativo = p.de === filtros.de && p.ate === filtros.ate;
                            return (
                                <button
                                    key={p.rotulo}
                                    type="button"
                                    onClick={() => filtrar(p.de, p.ate)}
                                    className="min-h-10 rounded-lg border px-3 text-sm font-medium"
                                    style={{
                                        borderColor: ativo ? 'var(--accent)' : 'var(--border)',
                                        background: ativo ? 'var(--accent-light)' : 'transparent',
                                        color: ativo ? 'var(--accent)' : 'var(--text-2)',
                                    }}
                                >
                                    {p.rotulo}
                                </button>
                            );
                        })}
                    </div>
                    <form
                        className="flex flex-wrap items-end gap-2"
                        onSubmit={e => { e.preventDefault(); filtrar(de, ate); }}
                    >
                        <div>
                            <label className="label mb-1" htmlFor="comissoes-de">De</label>
                            <input id="comissoes-de" type="date" value={de} max={ate} onChange={e => setDe(e.target.value)} className="input" />
                        </div>
                        <div>
                            <label className="label mb-1" htmlFor="comissoes-ate">Até</label>
                            <input id="comissoes-ate" type="date" value={ate} min={de} onChange={e => setAte(e.target.value)} className="input" />
                        </div>
                        <button type="submit" className="btn-secondary min-h-11">Ver</button>
                        <a href={route('tenant.comissoes.exportar', { de: filtros.de, ate: filtros.ate })} className="btn-secondary min-h-11">
                            Baixar planilha
                        </a>
                    </form>
                </div>

                <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    {[
                        { rotulo: 'Atendimentos', valor: String(totais.atendimentos) },
                        { rotulo: 'Faturamento', valor: brl(totais.faturamento) },
                        { rotulo: 'Comissões', valor: brl(totais.comissao) },
                        { rotulo: 'Faltas', valor: String(totais.faltas) },
                    ].map(item => (
                        <div key={item.rotulo} className="card p-4">
                            <p className="text-xs" style={{ color: 'var(--text-3)' }}>{item.rotulo}</p>
                            <p className="mt-1 font-titulo text-xl tabular-nums text-primary">{item.valor}</p>
                        </div>
                    ))}
                </div>

                {semPercentual && podeEditar && (
                    <p className="py-1 pl-4 text-[13px]" style={{ borderLeft: '3px solid var(--amber-text)', color: 'var(--text-2)' }}>
                        Há profissionais sem percentual de comissão.{' '}
                        <Link href={route('tenant.profissionais.index')} className="font-medium underline underline-offset-4" style={{ color: 'var(--accent)' }}>
                            Definir em Profissionais
                        </Link>
                        .
                    </p>
                )}

                <div className="card overflow-x-auto">
                    {relatorio.linhas.length === 0 ? (
                        <p className="p-5 text-sm" style={{ color: 'var(--text-3)' }}>Nenhum profissional cadastrado.</p>
                    ) : (
                        <table className="w-full min-w-[640px] text-sm">
                            <thead>
                                <tr className="text-left text-xs" style={{ color: 'var(--text-3)', borderBottom: '1px solid var(--border)' }}>
                                    <th className="px-4 py-3 font-medium">Profissional</th>
                                    <th className="px-4 py-3 text-right font-medium">Atendimentos</th>
                                    <th className="px-4 py-3 text-right font-medium">Faturamento</th>
                                    <th className="px-4 py-3 text-right font-medium">Comissão</th>
                                    <th className="px-4 py-3 text-right font-medium">Ticket médio</th>
                                    <th className="px-4 py-3 text-right font-medium">Faltas</th>
                                    <th className="px-4 py-3 text-right font-medium">Cancelados</th>
                                </tr>
                            </thead>
                            <tbody>
                                {relatorio.linhas.map(l => (
                                    <tr key={l.profissional_id} style={{ borderBottom: '1px solid var(--border)' }}>
                                        <td className="px-4 py-3 font-medium text-primary">{l.nome}</td>
                                        <td className="px-4 py-3 text-right tabular-nums">{l.atendimentos}</td>
                                        <td className="px-4 py-3 text-right tabular-nums">{brl(l.faturamento)}</td>
                                        <td className="px-4 py-3 text-right tabular-nums">
                                            {l.comissao === null ? (
                                                <span style={{ color: 'var(--text-3)' }}>—</span>
                                            ) : (
                                                <>
                                                    {brl(l.comissao)}
                                                    <span className="block text-xs" style={{ color: 'var(--text-3)' }}>
                                                        {l.comissao_percentual!.toLocaleString('pt-BR', { maximumFractionDigits: 2 })}%
                                                    </span>
                                                </>
                                            )}
                                        </td>
                                        <td className="px-4 py-3 text-right tabular-nums">{l.ticket_medio === null ? '—' : brl(l.ticket_medio)}</td>
                                        <td className="px-4 py-3 text-right tabular-nums">{l.faltas}</td>
                                        <td className="px-4 py-3 text-right tabular-nums">{l.cancelados}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                </div>

                <p className="text-xs" style={{ color: 'var(--text-3)' }}>
                    Conta como atendimento o horário que já passou, não foi cancelado e não virou falta. O faturamento usa o valor registrado em cada agendamento.
                </p>
            </div>
        </AppLayout>
    );
}
