import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import AgendaViewTabs from '@/Components/AgendaViewTabs';
import Modal from '@/Components/Modal';
import EmptyState from '@/Components/UI/EmptyState';
import FormField from '@/Components/UI/FormField';
import StatusBadge from '@/Components/UI/StatusBadge';
import { PageProps } from '@/types';
import { formatarTelefone } from '@/lib/telefone';
import { useConfirm } from '@/hooks/useConfirm';

interface Entrada {
    id: number;
    cliente_nome: string;
    cliente_telefone: string;
    status: 'aguardando' | 'oferecido';
    servico: string | null;
    profissional: string | null;
    periodo: string | null;
    faixa: string | null;
    entrou_em: string | null;
    oferta_expira_em: string | null;
}

interface Atendido {
    id: number;
    cliente_nome: string;
    cliente_telefone: string;
    servico: string | null;
    profissional: string | null;
    atendido_em: string | null;
}

interface Props extends PageProps {
    entradas: Entrada[];
    atendidos: Atendido[];
    profissionais: { id: number; nome: string }[];
    servicos: { id: number; nome: string }[];
    minutosOferta: number;
    whatsappConectado: boolean;
}

const TURNOS = [
    { id: 'manha', label: 'Manhã', inicio: '06:00', fim: '11:59' },
    { id: 'tarde', label: 'Tarde', inicio: '12:00', fim: '17:59' },
    { id: 'noite', label: 'Noite', inicio: '18:00', fim: '23:00' },
];

function maskTelefone(value: string) {
    const digits = value.replace(/\D/g, '').slice(0, 11);
    if (digits.length <= 2) return digits;
    if (digits.length <= 6) return `(${digits.slice(0, 2)}) ${digits.slice(2)}`;
    if (digits.length <= 10) return `(${digits.slice(0, 2)}) ${digits.slice(2, 6)}-${digits.slice(6)}`;
    return `(${digits.slice(0, 2)}) ${digits.slice(2, 7)}-${digits.slice(7)}`;
}

function hora(iso: string | null) {
    return iso ? new Date(iso).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' }) : '';
}

export default function ListaEsperaIndex({ entradas, atendidos, profissionais, servicos, minutosOferta, whatsappConectado }: Props) {
    const [aberto, setAberto] = useState(false);
    const { confirm, modal } = useConfirm();
    const form = useForm({
        cliente_nome: '',
        cliente_telefone: '',
        servico_id: '',
        profissional_id: '',
        data_inicial: '',
        data_final: '',
        hora_inicio: '',
        hora_fim: '',
    });

    const abrir = () => {
        form.reset();
        form.clearErrors();
        setAberto(true);
    };

    const salvar = (event: React.FormEvent) => {
        event.preventDefault();
        form.post(route('tenant.lista-espera.store'), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setAberto(false);
            },
        });
    };

    const remover = async (entrada: Entrada) => {
        const ok = await confirm({
            title: 'Remover da lista de espera?',
            message: entrada.status === 'oferecido'
                ? `${entrada.cliente_nome} tem uma vaga oferecida agora. Ao remover, a vaga passa para a próxima pessoa.`
                : `${entrada.cliente_nome} deixa de ser avisada quando abrir um horário.`,
            confirmLabel: 'Remover',
            variant: 'danger',
        });
        if (ok) router.delete(route('tenant.lista-espera.destroy', entrada.id), { preserveScroll: true });
    };

    const turnoAtivo = TURNOS.find(t => t.inicio === form.data.hora_inicio && t.fim === form.data.hora_fim)?.id;

    return (
        <AppLayout title="Agenda" subtitle="Lista de espera: avisamos por WhatsApp quando um horário cancelado serve para quem espera">
            <Head title="Agenda — Lista de espera" />
            {modal}
            <AgendaViewTabs active="espera" />

            <div className="mx-auto max-w-3xl space-y-4 py-4 sm:p-6">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <p className="text-sm" style={{ color: 'var(--text-2)' }}>
                        Quando alguém cancela, a primeira pessoa da fila que serve recebe a vaga e tem {minutosOferta} minutos para responder SIM.{' '}
                        <Link href={route('tenant.regras-agendamento.index')} className="underline">Mudar o prazo</Link>
                    </p>
                    {/* Com a lista vazia o botão já aparece no aviso abaixo. */}
                    {entradas.length > 0 && (
                        <button type="button" onClick={abrir} className="btn-primary min-h-11 shrink-0 justify-center">Adicionar à lista</button>
                    )}
                </div>

                {!whatsappConectado && (
                    <p className="rounded-xl px-4 py-3 text-sm" style={{ background: 'var(--amber-bg, rgba(245,158,11,0.1))', color: 'var(--amber-text)' }}>
                        O WhatsApp está desconectado: as vagas só são oferecidas quando ele estiver conectado.
                    </p>
                )}

                <div className="card overflow-hidden">
                    {entradas.length === 0 ? (
                        <EmptyState
                            title="Ninguém na lista de espera"
                            description="Adicione quem quer um horário que ainda não existe. Quando alguém cancelar, a gente avisa."
                            action={<button type="button" onClick={abrir} className="btn-primary min-h-11">Adicionar à lista</button>}
                        />
                    ) : (
                        <ul className="divide-y" style={{ borderColor: 'var(--border)' }}>
                            {entradas.map((entrada, index) => (
                                <li key={entrada.id} className="flex items-start gap-3 px-4 py-3.5">
                                    <span className="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-xs font-semibold" style={{ background: 'var(--accent-light)', color: 'var(--accent)' }}>
                                        {index + 1}
                                    </span>
                                    <div className="min-w-0 flex-1">
                                        <p className="truncate text-sm font-medium text-primary">{entrada.cliente_nome}</p>
                                        <p className="text-xs" style={{ color: 'var(--text-3)' }}>{formatarTelefone(entrada.cliente_telefone)}</p>
                                        <p className="mt-1 text-xs" style={{ color: 'var(--text-2)' }}>
                                            {[entrada.servico ?? 'Qualquer serviço', entrada.profissional ?? 'qualquer profissional', entrada.periodo ?? 'qualquer dia', entrada.faixa].filter(Boolean).join(' · ')}
                                        </p>
                                        {entrada.status === 'oferecido' && (
                                            <div className="mt-1.5">
                                                <StatusBadge tone="warning" dot>
                                                    Vaga oferecida{entrada.oferta_expira_em ? `, responde até ${hora(entrada.oferta_expira_em)}` : ''}
                                                </StatusBadge>
                                            </div>
                                        )}
                                    </div>
                                    <button type="button" onClick={() => remover(entrada)} className="btn-secondary min-h-10 shrink-0" aria-label={`Remover ${entrada.cliente_nome} da lista`}>
                                        Remover
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>

                {atendidos.length > 0 && (
                    <div className="card p-4">
                        <h2 className="text-sm font-semibold text-primary">Encaixados pela lista nos últimos dias</h2>
                        <ul className="mt-2 space-y-1.5">
                            {atendidos.map(item => (
                                <li key={item.id} className="text-xs" style={{ color: 'var(--text-2)' }}>
                                    {item.cliente_nome} · {formatarTelefone(item.cliente_telefone)}
                                    {item.atendido_em ? ` · ${new Date(item.atendido_em).toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' })}` : ''}
                                </li>
                            ))}
                        </ul>
                    </div>
                )}
            </div>

            <Modal show={aberto} maxWidth="md" onClose={() => setAberto(false)}>
                <form onSubmit={salvar} className="p-5">
                    <h2 className="text-lg font-semibold text-primary">Adicionar à lista de espera</h2>
                    <p className="mt-1 text-xs" style={{ color: 'var(--text-3)' }}>Deixe em branco o que não importa: a pessoa será avisada de qualquer horário que servir.</p>
                    <div className="mt-4 space-y-4">
                        <FormField label="Nome" htmlFor="le-nome" error={form.errors.cliente_nome} required>
                            <input id="le-nome" autoFocus className="input" maxLength={120} value={form.data.cliente_nome} onChange={e => form.setData('cliente_nome', e.target.value)} />
                        </FormField>
                        <FormField label="Telefone com DDD" htmlFor="le-tel" error={form.errors.cliente_telefone} required>
                            <input id="le-tel" className="input" inputMode="tel" autoComplete="tel" placeholder="(54) 99999-1234" value={form.data.cliente_telefone} onChange={e => form.setData('cliente_telefone', maskTelefone(e.target.value))} />
                        </FormField>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <FormField label="Serviço" htmlFor="le-servico" error={form.errors.servico_id}>
                                <select id="le-servico" className="input" value={form.data.servico_id} onChange={e => form.setData('servico_id', e.target.value)}>
                                    <option value="">Qualquer</option>
                                    {servicos.map(s => <option key={s.id} value={s.id}>{s.nome}</option>)}
                                </select>
                            </FormField>
                            <FormField label="Profissional" htmlFor="le-prof" error={form.errors.profissional_id}>
                                <select id="le-prof" className="input" value={form.data.profissional_id} onChange={e => form.setData('profissional_id', e.target.value)}>
                                    <option value="">Qualquer</option>
                                    {profissionais.map(p => <option key={p.id} value={p.id}>{p.nome}</option>)}
                                </select>
                            </FormField>
                            <FormField label="A partir do dia" htmlFor="le-ini" error={form.errors.data_inicial}>
                                <input id="le-ini" type="date" className="input" value={form.data.data_inicial} onChange={e => form.setData('data_inicial', e.target.value)} />
                            </FormField>
                            <FormField label="Até o dia" htmlFor="le-fim" error={form.errors.data_final} hint="Vazio com um dia escolhido: só esse dia.">
                                <input id="le-fim" type="date" className="input" min={form.data.data_inicial || undefined} value={form.data.data_final} onChange={e => form.setData('data_final', e.target.value)} />
                            </FormField>
                        </div>
                        <div>
                            <span className="label mb-1.5 block">Período do dia</span>
                            <div className="flex flex-wrap gap-2">
                                {[{ id: '', label: 'Qualquer', inicio: '', fim: '' }, ...TURNOS].map(t => {
                                    const ativo = t.id === '' ? !form.data.hora_inicio && !form.data.hora_fim : turnoAtivo === t.id;
                                    return (
                                        <button
                                            key={t.id || 'qualquer'}
                                            type="button"
                                            onClick={() => form.setData(d => ({ ...d, hora_inicio: t.inicio, hora_fim: t.fim }))}
                                            className="min-h-10 rounded-full px-3 text-xs font-medium"
                                            style={{
                                                background: ativo ? 'var(--accent-light)' : 'var(--bg-surface-2)',
                                                color: ativo ? 'var(--accent)' : 'var(--text-2)',
                                                border: '1px solid ' + (ativo ? 'var(--accent)' : 'var(--border)'),
                                            }}
                                        >
                                            {t.label}
                                        </button>
                                    );
                                })}
                            </div>
                            <div className="mt-2 grid grid-cols-2 gap-3">
                                <FormField label="Das" htmlFor="le-hi" error={form.errors.hora_inicio}>
                                    <input id="le-hi" type="time" className="input" value={form.data.hora_inicio} onChange={e => form.setData('hora_inicio', e.target.value)} />
                                </FormField>
                                <FormField label="Às" htmlFor="le-hf" error={form.errors.hora_fim}>
                                    <input id="le-hf" type="time" className="input" value={form.data.hora_fim} onChange={e => form.setData('hora_fim', e.target.value)} />
                                </FormField>
                            </div>
                        </div>
                    </div>
                    <div className="mt-5 flex gap-2">
                        <button type="button" onClick={() => setAberto(false)} className="btn-secondary min-h-11 flex-1 justify-center">Cancelar</button>
                        <button type="submit" disabled={form.processing || !form.data.cliente_nome || !form.data.cliente_telefone} className="btn-primary min-h-11 flex-1 justify-center">
                            {form.processing ? 'Salvando…' : 'Adicionar'}
                        </button>
                    </div>
                </form>
            </Modal>
        </AppLayout>
    );
}
