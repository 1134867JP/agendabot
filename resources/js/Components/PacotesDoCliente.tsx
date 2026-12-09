import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';

export interface PacoteCliente {
    id: number;
    nome: string;
    sessoes_total: number;
    sessoes_usadas: number;
    saldo: number;
    valor_pago: number;
    comprado_em: string;
    expira_em: string | null;
    vencido: boolean;
}

export interface PacoteVenda {
    id: number;
    nome: string;
    sessoes: number;
    valor: number;
}

const brl = (n: number) => n.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
const data = (iso: string) => new Date(`${iso}T12:00:00`).toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit', year: '2-digit' });

/** Pacotes do cliente (saldo de sessões) e venda de um novo. */
export default function PacotesDoCliente({ clienteId, pacotes, disponiveis }: { clienteId: number; pacotes: PacoteCliente[]; disponiveis: PacoteVenda[] }) {
    const [vendendo, setVendendo] = useState(false);
    const form = useForm({ pacote_id: disponiveis[0]?.id ?? 0, valor_pago: disponiveis[0] ? String(disponiveis[0].valor) : '' });

    if (pacotes.length === 0 && disponiveis.length === 0) return null;

    const escolher = (id: number) => {
        const pacote = disponiveis.find(p => p.id === id);
        form.setData({ pacote_id: id, valor_pago: pacote ? String(pacote.valor) : '' });
    };

    const vender = (e: React.FormEvent) => {
        e.preventDefault();
        form.post(route('tenant.clientes.pacotes.store', clienteId), {
            preserveScroll: true,
            onSuccess: () => setVendendo(false),
        });
    };

    const remover = (id: number) => {
        if (!window.confirm('Remover esta venda de pacote? Use só para corrigir um registro feito por engano.')) return;
        router.delete(route('tenant.clientes.pacotes.destroy', [clienteId, id]), { preserveScroll: true });
    };

    return (
        <div className="card mb-4 p-4 sm:p-5">
            <div className="mb-3 flex items-start justify-between gap-3">
                <div>
                    <p className="text-sm font-semibold text-primary">Pacotes</p>
                    <p className="mt-0.5 text-xs" style={{ color: 'var(--text-3)' }}>
                        Agendamentos do serviço do pacote usam o saldo sozinhos. Cancelar devolve a sessão; falta consome.
                    </p>
                </div>
                {disponiveis.length > 0 && !vendendo && (
                    <button type="button" onClick={() => setVendendo(true)} className="btn-secondary min-h-10 shrink-0 px-3 text-xs">
                        Vender pacote
                    </button>
                )}
            </div>

            {vendendo && (
                <form onSubmit={vender} className="mb-4 grid gap-3 rounded-xl p-3 sm:grid-cols-[1fr_140px_auto]" style={{ border: '1px solid var(--border)' }}>
                    <div>
                        <label className="label mb-1" htmlFor="vender-pacote">Pacote</label>
                        <select id="vender-pacote" value={form.data.pacote_id} onChange={e => escolher(Number(e.target.value))} className="input">
                            {disponiveis.map(p => (
                                <option key={p.id} value={p.id}>{p.nome} · {p.sessoes} sessões · {brl(p.valor)}</option>
                            ))}
                        </select>
                        {form.errors.pacote_id && <p className="mt-1 text-xs text-red-400">{form.errors.pacote_id}</p>}
                    </div>
                    <div>
                        <label className="label mb-1" htmlFor="vender-valor">Valor pago</label>
                        <input id="vender-valor" type="number" inputMode="decimal" min={0} step="0.01" value={form.data.valor_pago} onChange={e => form.setData('valor_pago', e.target.value)} className="input" />
                        {form.errors.valor_pago && <p className="mt-1 text-xs text-red-400">{form.errors.valor_pago}</p>}
                    </div>
                    <div className="flex items-end gap-2">
                        <button type="button" onClick={() => setVendendo(false)} className="btn-secondary min-h-11">Cancelar</button>
                        <button type="submit" disabled={form.processing} className="btn-primary min-h-11">{form.processing ? 'Salvando…' : 'Registrar'}</button>
                    </div>
                </form>
            )}

            {pacotes.length === 0 ? (
                <p className="text-sm" style={{ color: 'var(--text-3)' }}>Nenhum pacote comprado.</p>
            ) : (
                <ul className="space-y-2">
                    {pacotes.map(p => (
                        <li key={p.id} className="flex items-center justify-between gap-3 rounded-xl px-3 py-2.5" style={{ border: '1px solid var(--border)', opacity: p.vencido || p.saldo === 0 ? 0.65 : 1 }}>
                            <div className="min-w-0">
                                <p className="truncate text-sm font-medium text-primary">{p.nome}</p>
                                <p className="text-xs" style={{ color: 'var(--text-3)' }}>
                                    Comprado em {data(p.comprado_em)} · {brl(p.valor_pago)}
                                    {p.expira_em && <> · {p.vencido ? 'venceu' : 'vale até'} {data(p.expira_em)}</>}
                                </p>
                            </div>
                            <div className="flex shrink-0 items-center gap-2">
                                <span className={`badge ${p.saldo > 0 && !p.vencido ? 'badge-green' : 'badge-gray'}`}>
                                    {p.saldo} de {p.sessoes_total} {p.saldo === 1 ? 'sessão' : 'sessões'}
                                </span>
                                {p.sessoes_usadas === 0 && disponiveis.length > 0 && (
                                    <button type="button" onClick={() => remover(p.id)} className="text-xs underline underline-offset-4" style={{ color: 'var(--text-3)' }}>
                                        Remover
                                    </button>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
