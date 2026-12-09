import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import ConfiguracoesLayout from '@/Layouts/ConfiguracoesLayout';
import EmptyState from '@/Components/UI/EmptyState';
import { useConfirm } from '@/hooks/useConfirm';
import { PageProps } from '@/types';

interface Pacote {
    id: number;
    nome: string;
    servico_id: number;
    servico_nome: string | null;
    sessoes: number;
    valor: number | string;
    validade_dias: number | null;
    ativo: boolean;
    vendidos: number;
}

interface Servico {
    id: number;
    nome: string;
    valor_min: number | string | null;
}

interface Props extends PageProps {
    pacotes: Pacote[];
    servicos: Servico[];
}

const brl = (n: number) => n.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

const VALIDADES = [
    { valor: '', rotulo: 'Sem validade' },
    { valor: '30', rotulo: '30 dias' },
    { valor: '60', rotulo: '60 dias' },
    { valor: '90', rotulo: '90 dias' },
    { valor: '180', rotulo: '6 meses' },
    { valor: '365', rotulo: '1 ano' },
];

function PacoteForm({ pacote, servicos, onClose }: { pacote?: Pacote; servicos: Servico[]; onClose: () => void }) {
    const form = useForm({
        nome: pacote?.nome ?? '',
        servico_id: pacote?.servico_id ?? servicos[0]?.id ?? 0,
        sessoes: String(pacote?.sessoes ?? 4),
        valor: pacote ? String(pacote.valor) : '',
        validade_dias: pacote?.validade_dias ? String(pacote.validade_dias) : '90',
        ativo: pacote?.ativo ?? true,
    });

    const servico = servicos.find(s => s.id === Number(form.data.servico_id));
    const avulso = servico?.valor_min ? Number(servico.valor_min) * Number(form.data.sessoes || 0) : null;
    const valor = Number(form.data.valor || 0);
    const desconto = avulso && valor > 0 && valor < avulso ? Math.round((1 - valor / avulso) * 100) : null;

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.transform(dados => ({ ...dados, validade_dias: dados.validade_dias === '' ? null : dados.validade_dias }));
        const opcoes = { preserveScroll: true, onSuccess: onClose };
        if (pacote) form.put(route('tenant.pacotes.update', pacote.id), opcoes);
        else form.post(route('tenant.pacotes.store'), opcoes);
    };

    return (
        <form onSubmit={submit} className="card space-y-4 p-4 sm:p-6" style={{ borderColor: 'var(--accent)' }}>
            <h2 className="font-semibold text-primary">{pacote ? 'Editar pacote' : 'Novo pacote'}</h2>

            <div className="grid gap-4 sm:grid-cols-2">
                <div>
                    <label className="label mb-1" htmlFor="pacote-nome">Nome *</label>
                    <input id="pacote-nome" value={form.data.nome} onChange={e => form.setData('nome', e.target.value)} className="input" maxLength={120} placeholder="Ex.: 4 cortes no mês" autoFocus required />
                    {form.errors.nome && <p className="mt-1 text-xs text-red-400">{form.errors.nome}</p>}
                </div>
                <div>
                    <label className="label mb-1" htmlFor="pacote-servico">Serviço *</label>
                    <select id="pacote-servico" value={form.data.servico_id} onChange={e => form.setData('servico_id', Number(e.target.value))} className="input" required>
                        {servicos.map(s => <option key={s.id} value={s.id}>{s.nome}</option>)}
                    </select>
                    {form.errors.servico_id && <p className="mt-1 text-xs text-red-400">{form.errors.servico_id}</p>}
                </div>
                <div>
                    <label className="label mb-1" htmlFor="pacote-sessoes">Sessões *</label>
                    <input id="pacote-sessoes" type="number" inputMode="numeric" min={2} max={100} value={form.data.sessoes} onChange={e => form.setData('sessoes', e.target.value)} className="input" required />
                    {form.errors.sessoes && <p className="mt-1 text-xs text-red-400">{form.errors.sessoes}</p>}
                </div>
                <div>
                    <label className="label mb-1" htmlFor="pacote-valor">Valor do pacote (R$) *</label>
                    <input id="pacote-valor" type="number" inputMode="decimal" min={0} step="0.01" value={form.data.valor} onChange={e => form.setData('valor', e.target.value)} className="input" required />
                    {form.errors.valor && <p className="mt-1 text-xs text-red-400">{form.errors.valor}</p>}
                    {avulso !== null && avulso > 0 && (
                        <p className="mt-1 text-xs" style={{ color: 'var(--text-3)' }}>
                            Avulso sairia {brl(avulso)}{desconto ? ` · ${desconto}% de desconto` : ''}.
                        </p>
                    )}
                </div>
                <div>
                    <label className="label mb-1" htmlFor="pacote-validade">Validade</label>
                    <select id="pacote-validade" value={form.data.validade_dias} onChange={e => form.setData('validade_dias', e.target.value)} className="input">
                        {VALIDADES.map(v => <option key={v.valor} value={v.valor}>{v.rotulo}</option>)}
                    </select>
                    {form.errors.validade_dias && <p className="mt-1 text-xs text-red-400">{form.errors.validade_dias}</p>}
                </div>
            </div>

            {pacote && (
                <label className="flex items-center gap-2 text-sm text-secondary">
                    <input type="checkbox" checked={form.data.ativo} onChange={e => form.setData('ativo', e.target.checked)} />
                    Disponível para venda
                </label>
            )}

            <div className="flex flex-col-reverse gap-2 sm:flex-row">
                <button type="button" onClick={onClose} className="btn-secondary justify-center">Cancelar</button>
                <button type="submit" disabled={form.processing} className="btn-primary justify-center">
                    {form.processing ? 'Salvando…' : pacote ? 'Salvar alterações' : 'Criar pacote'}
                </button>
            </div>
        </form>
    );
}

export default function PacotesIndex({ pacotes, servicos }: Props) {
    const [criando, setCriando] = useState(false);
    const [editando, setEditando] = useState<number | null>(null);
    const { confirm, modal } = useConfirm();

    const excluir = async (pacote: Pacote) => {
        const ok = await confirm({
            title: pacote.vendidos > 0 ? 'Desativar pacote?' : 'Excluir pacote?',
            message: pacote.vendidos > 0
                ? 'Ele já foi vendido, então só sai da lista de venda. Quem comprou continua com o saldo.'
                : 'O pacote será removido.',
            confirmLabel: pacote.vendidos > 0 ? 'Desativar' : 'Excluir',
            variant: 'danger',
        });
        if (ok) router.delete(route('tenant.pacotes.destroy', pacote.id), { preserveScroll: true });
    };

    return (
        <ConfiguracoesLayout title="Pacotes" subtitle="Venda várias sessões de uma vez; a agenda desconta o saldo sozinha">
            <Head title="Pacotes" />
            {modal}

            <div className="mb-4 flex min-h-11 items-center justify-between gap-3">
                <p className="text-sm text-muted">
                    {pacotes.length} {pacotes.length === 1 ? 'pacote' : 'pacotes'}
                </p>
                {!criando && servicos.length > 0 && (
                    <button type="button" onClick={() => { setCriando(true); setEditando(null); }} className="btn-primary">
                        + Novo pacote
                    </button>
                )}
            </div>

            <div className="space-y-3">
                {criando && <PacoteForm servicos={servicos} onClose={() => setCriando(false)} />}

                {pacotes.length === 0 && !criando && (
                    <div className="card overflow-hidden">
                        <EmptyState
                            title={servicos.length === 0 ? 'Cadastre um serviço primeiro' : 'Nenhum pacote ainda'}
                            description={servicos.length === 0
                                ? 'Todo pacote é de um serviço. Crie seus serviços e volte aqui.'
                                : 'Ex.: "4 cortes" ou "10 sessões de drenagem". Venda pela ficha do cliente; cada agendamento do serviço usa uma sessão.'}
                        />
                    </div>
                )}

                {pacotes.map(p => editando === p.id ? (
                    <PacoteForm key={p.id} pacote={p} servicos={servicos} onClose={() => setEditando(null)} />
                ) : (
                    <div key={p.id} className="card flex items-center justify-between gap-3 p-4" style={{ opacity: p.ativo ? 1 : 0.6 }}>
                        <div className="min-w-0">
                            <p className="truncate font-medium text-primary">
                                {p.nome}
                                {!p.ativo && <span className="badge badge-gray ml-2">Fora de venda</span>}
                            </p>
                            <p className="mt-0.5 text-xs" style={{ color: 'var(--text-3)' }}>
                                {p.sessoes}× {p.servico_nome ?? 'serviço removido'} · {brl(Number(p.valor))}
                                {' · '}{p.validade_dias ? `vale ${p.validade_dias} dias` : 'sem validade'}
                                {p.vendidos > 0 && ` · ${p.vendidos} ${p.vendidos === 1 ? 'vendido' : 'vendidos'}`}
                            </p>
                        </div>
                        <div className="flex shrink-0 gap-2">
                            <button type="button" onClick={() => { setEditando(p.id); setCriando(false); }} className="btn-secondary min-h-10 px-3 text-xs">Editar</button>
                            <button type="button" onClick={() => excluir(p)} className="btn-secondary min-h-10 px-3 text-xs" style={{ color: 'var(--danger-text)' }}>
                                {p.vendidos > 0 ? 'Desativar' : 'Excluir'}
                            </button>
                        </div>
                    </div>
                ))}
            </div>
        </ConfiguracoesLayout>
    );
}
