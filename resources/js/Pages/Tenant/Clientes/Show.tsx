import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import { PageProps, Tenant } from '@/types';
import { formatarTelefone } from '@/lib/telefone';
import { useConfirm } from '@/hooks/useConfirm';
import { iniciais } from '@/lib/iniciais';
import PacotesDoCliente, { PacoteCliente, PacoteVenda } from '@/Components/PacotesDoCliente';

interface Cliente {
    id: number;
    nome: string;
    telefone: string;
    created_at: string;
    observacoes: string | null;
    mensagens_automaticas_desativadas_em: string | null;
    mensagens_automaticas_alteradas_em: string | null;
    mensagens_automaticas_alteradas_por: 'cliente' | 'equipe' | null;
}

interface AgendamentoCliente {
    id: number;
    data_hora: string | null;
    inicio: string | null;
    duracao_minutos: number;
    status: string;
    origem: string;
    no_show?: boolean | null;
    profissional?: { nome: string } | null;
    servico?: { nome: string } | null;
    servicos_nome?: string | null;
}

interface ConversaCliente {
    id: number;
    status_v2: string;
    ultima_mensagem_em: string | null;
    updated_at: string;
}

interface ResumoCliente {
    realizados: number;
    faltas: number;
    gasto: number;
    ultima_visita: string | null;
    proximo: { id: number; inicio: string | null; servico: string | null; profissional: string | null } | null;
}

interface Props extends PageProps {
    cliente: Cliente;
    agendamentos: AgendamentoCliente[];
    conversas: ConversaCliente[];
    resumo: ResumoCliente;
    pacotes: PacoteCliente[];
    pacotesDisponiveis: PacoteVenda[];
}

const AVATAR_COLORS = [
    ['#6366f1', 'rgba(99,102,241,0.15)'],
    ['#00a884', 'rgba(0,168,132,0.15)'],
    ['#f59e0b', 'rgba(245,158,11,0.15)'],
    ['#ef4444', 'rgba(239,68,68,0.15)'],
    ['#8b5cf6', 'rgba(139,92,246,0.15)'],
    ['#06b6d4', 'rgba(6,182,212,0.15)'],
];

function Avatar({ nome, size = 44 }: { nome: string; size?: number }) {
    const [fg, bg] = AVATAR_COLORS[(nome.charCodeAt(0) || 0) % AVATAR_COLORS.length];
    const initials = iniciais(nome);
    return (
        <div
            className="flex shrink-0 items-center justify-center rounded-full font-semibold"
            style={{ width: size, height: size, background: bg, color: fg, fontSize: size * 0.35 }}
        >
            {initials}
        </div>
    );
}


const STATUS_BADGE: Record<string, string> = {
    agendado:   'badge-green',
    confirmado: 'badge-green',
    cancelado:  'badge-red',
    concluido:  'badge-gray',
};
const STATUS_LABEL: Record<string, string> = {
    agendado:   'Agendado',
    confirmado: 'Confirmado',
    cancelado:  'Cancelado',
    concluido:  'Concluído',
};

const CONVERSA_STATUS_LABEL: Record<string, string> = {
    ativa:                    'Ativa',
    aguardando_humano:        'Aguardando equipe',
    em_atendimento_humano:    'Em atendimento',
    encerrada:                'Encerrada',
};

const CONVERSA_STATUS_BADGE: Record<string, string> = {
    ativa:                    'badge-green',
    aguardando_humano:        'badge-yellow',
    em_atendimento_humano:    'badge-blue',
    encerrada:                'badge-gray',
};

/** "qua, 9 dez · 17:30"; o ano só aparece quando não é o atual. */
function fmtDt(iso: string | null) {
    if (!iso) return '—';
    const d = new Date(iso);
    const outroAno = d.getFullYear() !== new Date().getFullYear();
    const dia = d.toLocaleDateString('pt-BR', {
        weekday: 'short', day: 'numeric', month: 'short', ...(outroAno ? { year: 'numeric' } : {}), timeZone: 'America/Sao_Paulo',
    }).replace(/\./g, '');
    const hora = d.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit', timeZone: 'America/Sao_Paulo' });
    return `${dia} · ${hora}`;
}

function fmtDiaCurto(iso: string | null) {
    if (!iso) return '';
    return new Date(iso).toLocaleDateString('pt-BR', { day: 'numeric', month: 'short', timeZone: 'America/Sao_Paulo' }).replace(/\./g, '');
}

const brl = (v: number) => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

function fmtRelativo(iso: string | null) {
    if (!iso) return '—';
    const diff = Date.now() - new Date(iso).getTime();
    const min = Math.floor(diff / 60000);
    if (min < 1) return 'agora';
    if (min < 60) return `${min}min atrás`;
    const h = Math.floor(min / 60);
    if (h < 24) return `${h}h atrás`;
    return `${Math.floor(h / 24)}d atrás`;
}

function fmtDiaMes(iso: string | null) {
    if (!iso) return '';
    return new Date(iso).toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' });
}

function MensagensAutomaticas({ cliente, podeAlterar }: { cliente: Cliente; podeAlterar: boolean }) {
    const { confirm, modal: confirmModal } = useConfirm();
    const [salvando, setSalvando] = useState(false);
    const desativadas = cliente.mensagens_automaticas_desativadas_em !== null;
    const pedidoDoCliente = cliente.mensagens_automaticas_alteradas_por === 'cliente';

    const alterar = async () => {
        if (desativadas && pedidoDoCliente) {
            const ok = await confirm({
                title: 'Reativar mensagens automáticas',
                message: `${cliente.nome} pediu para não receber lembretes. Só reative se o cliente pediu para voltar.`,
                confirmLabel: 'Reativar',
                variant: 'warning',
            });
            if (!ok) return;
        }

        setSalvando(true);
        router.patch(
            route('tenant.clientes.mensagens-automaticas', cliente.id),
            { ativas: desativadas },
            { preserveScroll: true, onFinish: () => setSalvando(false) },
        );
    };

    return (
        <div className="card mb-4 p-4 sm:p-5">
            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div className="min-w-0">
                    <p className="text-sm font-semibold text-primary">Lembretes automáticos</p>
                    {desativadas ? (
                        <p className="mt-0.5 text-xs" style={{ color: 'var(--text-3)' }}>
                            <span className="font-medium" style={{ color: 'var(--amber-text)' }}>Não recebe mensagens automáticas desde {fmtDiaMes(cliente.mensagens_automaticas_desativadas_em)}</span>
                            {pedidoDoCliente ? ' · o cliente respondeu SAIR.' : ' · desligado pela equipe.'}
                            {' '}Respostas do atendimento continuam chegando.
                        </p>
                    ) : (
                        <p className="mt-0.5 text-xs" style={{ color: 'var(--text-3)' }}>
                            Recebe lembretes e confirmações pelo WhatsApp. Se responder SAIR, eles param.
                            {cliente.mensagens_automaticas_alteradas_em && ` Reativado em ${fmtDiaMes(cliente.mensagens_automaticas_alteradas_em)}.`}
                        </p>
                    )}
                </div>
                {podeAlterar && (
                    <button type="button" onClick={alterar} disabled={salvando} className="btn-secondary min-h-11 shrink-0">
                        {salvando ? 'Salvando…' : desativadas ? 'Reativar lembretes' : 'Parar lembretes'}
                    </button>
                )}
            </div>
            {confirmModal}
        </div>
    );
}

function DeleteModal({ nome, onConfirm, onCancel }: { nome: string; onConfirm: () => void; onCancel: () => void }) {
    return (
        <div className="fixed inset-0 z-50 flex items-end justify-center overflow-y-auto bg-black/50 backdrop-blur-xs sm:items-center sm:px-4 sm:py-6" role="dialog" aria-modal="true" aria-labelledby="excluir-cliente-title">
            <div className="glass-pop max-h-[92dvh] w-full max-w-sm overflow-y-auto overscroll-contain rounded-t-2xl p-5 pb-[max(1.25rem,env(safe-area-inset-bottom))] shadow-2xl sm:rounded-2xl sm:p-6" style={{ border: '1px solid var(--border-strong)' }}>
                <div className="mb-4 flex h-11 w-11 items-center justify-center rounded-full" style={{ background: 'rgba(239,68,68,0.1)' }}>
                    <svg width={20} height={20} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" className="text-red-400">
                        <polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6M14 11v6"/><path d="M9 6V4h6v2"/>
                    </svg>
                </div>
                <h3 id="excluir-cliente-title" className="text-base font-semibold text-primary">Excluir dados do cliente?</h3>
                <p className="mt-1.5 text-sm" style={{ color: 'var(--text-3)' }}>
                    Nome, telefone e conversas de <strong className="text-primary">{nome}</strong> serão apagados. Os agendamentos continuam nos relatórios, sem identificar a pessoa. Não dá para desfazer.
                </p>
                <div className="mt-5 flex gap-2.5">
                    <button
                        type="button"
                        onClick={onConfirm}
                        className="flex-1 rounded-xl py-2.5 text-sm font-medium text-white transition-opacity hover:opacity-90"
                        style={{ background: '#ef4444' }}
                    >
                        Excluir
                    </button>
                    <button
                        type="button"
                        onClick={onCancel}
                        className="flex-1 rounded-xl py-2.5 text-sm font-medium transition-colors"
                        style={{ background: 'var(--bg-surface-2)', border: '1px solid var(--border-strong)', color: 'var(--text-2)' }}
                    >
                        Cancelar
                    </button>
                </div>
            </div>
        </div>
    );
}

export default function ClienteShow({ cliente, agendamentos, conversas, resumo, pacotes, pacotesDisponiveis }: Props) {
    const [showDelete, setShowDelete] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const { currentTenant, auth, tenantPapel } = usePage<PageProps<{ currentTenant?: Tenant | null; tenantPapel?: string | null }>>().props;
    const podeAlterarMensagens = Boolean(auth.user.is_super_admin) || tenantPapel === 'admin';
    const modoAgendamento = (currentTenant?.modo_bot ?? 'agendamento') === 'agendamento';
    const notesForm = useForm({
        nome: cliente.nome,
        observacoes: cliente.observacoes ?? '',
    });

    const salvarObservacoes = (event: React.FormEvent) => {
        event.preventDefault();
        notesForm.patch(route('tenant.clientes.update', cliente.id), { preserveScroll: true });
    };

    const totalAgendamentos = agendamentos.length;
    const novoAgendamento = () => router.visit(route('tenant.agendamentos.index', { novo: 1, cliente: cliente.telefone }));

    const handleDelete = () => {
        setDeleting(true);
        router.delete(route('tenant.clientes.destroy', cliente.id), {
            onFinish: () => setDeleting(false),
        });
    };

    return (
        <AppLayout title={cliente.nome} subtitle={`Cliente desde ${new Date(cliente.created_at).toLocaleDateString('pt-BR', { month: 'long', year: 'numeric' })}`}>
            <Head title={cliente.nome} />

            <button
                onClick={() => router.visit(route('tenant.clientes.index'))}
                className="-ml-2 mb-3 flex min-h-11 items-center gap-1.5 rounded-lg px-2 text-xs transition-colors hover:bg-(--bg-surface-2) hover:text-primary"
                style={{ color: 'var(--text-3)' }}
            >
                <svg width={13} height={13} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                    <polyline points="15 18 9 12 15 6"/>
                </svg>
                Clientes
            </button>

            <div className="mb-4 grid gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
                {/* Contato + ações */}
                <div className="card p-4 sm:p-5">
                    <div className="flex items-center gap-4">
                        <Avatar nome={cliente.nome} size={52} />
                        <div className="min-w-0 flex-1">
                            <a href={`tel:+${cliente.telefone}`} className="text-base font-semibold text-primary hover:underline">
                                {formatarTelefone(cliente.telefone)}
                            </a>
                            <p className="mt-0.5 text-xs" style={{ color: 'var(--text-3)' }}>
                                {resumo.ultima_visita ? `Última visita em ${fmtDiaCurto(resumo.ultima_visita)}` : 'Ainda não veio'}
                            </p>
                        </div>
                    </div>

                    <div className="mt-4 grid grid-cols-2 gap-2">
                        {modoAgendamento && (
                            <button type="button" onClick={novoAgendamento} className="btn-primary min-h-11 justify-center">
                                Agendar
                            </button>
                        )}
                        <button
                            type="button"
                            onClick={() => router.visit(route('tenant.conversas.index', { nova: 1, telefone: cliente.telefone }))}
                            className={`btn-secondary min-h-11 justify-center ${modoAgendamento ? '' : 'col-span-2'}`}
                        >
                            Mensagem
                        </button>
                    </div>
                </div>

                {/* Números e próximo horário */}
                {modoAgendamento && (
                    <div className="card flex flex-col gap-3 p-4 sm:p-5">
                        {resumo.proximo ? (
                            <div className="rounded-xl px-3.5 py-3" style={{ background: 'var(--accent-light)', border: '1px solid color-mix(in srgb, var(--accent) 35%, transparent)' }}>
                                <p className="text-[11px] font-semibold uppercase tracking-wider" style={{ color: 'var(--accent)' }}>Próximo horário</p>
                                <p className="mt-1 text-sm font-semibold text-primary">{fmtDt(resumo.proximo.inicio)}</p>
                                <p className="mt-0.5 truncate text-xs" style={{ color: 'var(--text-2)' }}>
                                    {[resumo.proximo.servico, resumo.proximo.profissional && `com ${resumo.proximo.profissional}`].filter(Boolean).join(' ')}
                                </p>
                            </div>
                        ) : (
                            <div className="flex items-center justify-between gap-3 rounded-xl px-3.5 py-3" style={{ background: 'var(--bg-surface-2)' }}>
                                <p className="text-sm" style={{ color: 'var(--text-2)' }}>Nenhum horário marcado</p>
                                <button type="button" onClick={novoAgendamento} className="text-xs font-semibold" style={{ color: 'var(--accent)' }}>Agendar</button>
                            </div>
                        )}
                        <dl className="grid grid-cols-3 gap-2 text-center">
                            {[
                                { rotulo: resumo.realizados === 1 ? 'atendimento' : 'atendimentos', valor: String(resumo.realizados) },
                                { rotulo: resumo.faltas === 1 ? 'falta' : 'faltas', valor: String(resumo.faltas), alerta: resumo.faltas > 0 },
                                { rotulo: 'já gastou', valor: brl(resumo.gasto) },
                            ].map(item => (
                                <div key={item.rotulo} className="min-w-0 rounded-xl px-1 py-2.5" style={{ background: 'var(--bg-surface-2)' }}>
                                    <dd className="truncate text-base font-bold tabular-nums sm:text-lg" style={{ color: item.alerta ? 'var(--amber-text)' : 'var(--text-1)' }}>{item.valor}</dd>
                                    <dt className="mt-0.5 text-[11px]" style={{ color: 'var(--text-3)' }}>{item.rotulo}</dt>
                                </div>
                            ))}
                        </dl>
                    </div>
                )}
            </div>

            {modoAgendamento && <PacotesDoCliente clienteId={cliente.id} pacotes={pacotes} disponiveis={pacotesDisponiveis} />}

            <MensagensAutomaticas cliente={cliente} podeAlterar={podeAlterarMensagens} />

            <form onSubmit={salvarObservacoes} className="card mb-4 p-4 sm:p-5">
                <div className="mb-3 flex items-start justify-between gap-3">
                    <div>
                        <label htmlFor="cliente-observacoes" className="text-sm font-semibold text-primary">Anotações internas</label>
                        <p className="mt-0.5 text-xs" style={{ color: 'var(--text-3)' }}>Preferências e contexto para o próximo atendimento.</p>
                    </div>
                    {notesForm.wasSuccessful && <span className="text-xs" style={{ color: 'var(--jade)' }}>Salvo</span>}
                </div>
                <textarea
                    id="cliente-observacoes"
                    value={notesForm.data.observacoes}
                    onChange={event => notesForm.setData('observacoes', event.target.value)}
                    className="input min-h-24 resize-y"
                    maxLength={2000}
                    placeholder="Ex.: prefere horários pela manhã, serviço habitual, observações importantes…"
                />
                <div className="mt-3 flex items-center justify-between gap-3">
                    <span className="text-[10px]" style={{ color: 'var(--text-3)' }}>{notesForm.data.observacoes.length}/2000</span>
                    <button type="submit" disabled={notesForm.processing} className="btn-primary min-h-11">
                        {notesForm.processing ? 'Salvando…' : 'Salvar anotações'}
                    </button>
                </div>
            </form>

            {/* Agendamentos */}
            {modoAgendamento && <div className="card mb-4 overflow-hidden">
                <div className="flex items-center justify-between px-5 py-3.5" style={{ borderBottom: '1px solid var(--border)' }}>
                    <h3 className="text-sm font-semibold" style={{ color: 'var(--text-1)' }}>
                        Agendamentos
                    </h3>
                    <span className="rounded-full px-2 py-0.5 text-xs font-medium" style={{ background: 'var(--bg-surface-2)', color: 'var(--text-3)' }}>
                        {totalAgendamentos}
                    </span>
                </div>

                {agendamentos.length === 0 ? (
                    <div className="flex flex-col items-center gap-2 py-10">
                        <svg width={16} height={16} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" strokeLinejoin="round" style={{ color: 'var(--text-3)' }}>
                            <rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>
                        </svg>
                        <p className="text-xs" style={{ color: 'var(--text-3)' }}>Nenhum agendamento</p>
                        <button type="button" onClick={() => router.visit(route('tenant.agendamentos.index', { novo: 1, cliente: cliente.telefone }))} className="btn-primary mt-2 min-h-11 text-xs">Criar agendamento</button>
                    </div>
                ) : (
                    <div className="divide-y divide-(--border)" style={{ borderColor: 'var(--border)' }}>
                        {agendamentos.map(a => (
                            <div key={a.id} className="flex items-center justify-between gap-3 px-5 py-3">
                                <div className="min-w-0">
                                    <p className="truncate text-sm font-medium text-primary">
                                        {a.servicos_nome ?? a.servico?.nome ?? a.profissional?.nome ?? 'Serviço'}
                                    </p>
                                    <p className="mt-0.5 text-xs" style={{ color: 'var(--text-3)' }}>
                                        {fmtDt(a.data_hora ?? a.inicio)}
                                        {a.duracao_minutos ? ` · ${a.duracao_minutos} min` : ''}
                                        {a.profissional?.nome && (a.servicos_nome || a.servico?.nome) ? ` · ${a.profissional.nome}` : ''}
                                    </p>
                                </div>
                                {a.no_show ? (
                                    <span className="badge badge-red shrink-0">Faltou</span>
                                ) : (
                                    <span className={`badge shrink-0 ${STATUS_BADGE[a.status] ?? 'badge-gray'}`}>
                                        {STATUS_LABEL[a.status] ?? a.status}
                                    </span>
                                )}
                            </div>
                        ))}
                    </div>
                )}
            </div>}

            {/* Conversas */}
            <div className="card overflow-hidden">
                <div className="flex items-center justify-between px-5 py-3.5" style={{ borderBottom: '1px solid var(--border)' }}>
                    <h3 className="text-sm font-semibold" style={{ color: 'var(--text-1)' }}>
                        Conversas
                    </h3>
                    <span className="rounded-full px-2 py-0.5 text-xs font-medium" style={{ background: 'var(--bg-surface-2)', color: 'var(--text-3)' }}>
                        {conversas.length}
                    </span>
                </div>

                {conversas.length === 0 ? (
                    <div className="flex flex-col items-center gap-2 py-10">
                        <svg width={16} height={16} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" strokeLinejoin="round" style={{ color: 'var(--text-3)' }}>
                            <path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/>
                        </svg>
                        <p className="text-xs" style={{ color: 'var(--text-3)' }}>Nenhuma conversa</p>
                        <button type="button" onClick={() => router.visit(route('tenant.conversas.index', { nova: 1, telefone: cliente.telefone }))} className="btn-primary mt-2 min-h-11 text-xs">Iniciar conversa</button>
                    </div>
                ) : (
                    <div className="divide-y divide-(--border)" style={{ borderColor: 'var(--border)' }}>
                        {conversas.map(c => (
                            <button
                                key={c.id}
                                className="table-row-hover flex w-full items-center justify-between gap-3 px-5 py-3 text-left"
                                onClick={() => router.visit(route('tenant.conversas.index', { conversa_id: c.id }))}
                            >
                                <div className="min-w-0">
                                    <span className={`badge ${CONVERSA_STATUS_BADGE[c.status_v2] ?? 'badge-gray'}`}>
                                        {CONVERSA_STATUS_LABEL[c.status_v2] ?? c.status_v2}
                                    </span>
                                    <p className="mt-1 text-xs" style={{ color: 'var(--text-3)' }}>
                                        {fmtRelativo(c.ultima_mensagem_em ?? c.updated_at)}
                                    </p>
                                </div>
                                <svg width={12} height={12} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" style={{ color: 'var(--text-3)', flexShrink: 0 }}>
                                    <polyline points="9 18 15 12 9 6"/>
                                </svg>
                            </button>
                        ))}
                    </div>
                )}
            </div>

            {/* Fica no fim de propósito: é raro e não tem volta. */}
            <div className="mt-8 flex flex-col gap-3 rounded-xl px-4 py-4 sm:flex-row sm:items-center sm:justify-between" style={{ border: '1px solid var(--border)' }}>
                <div>
                    <p className="text-sm font-medium text-primary">Excluir dados do cliente</p>
                    <p className="mt-0.5 text-xs" style={{ color: 'var(--text-3)' }}>Para pedidos de exclusão (LGPD). O histórico de agendamentos fica anônimo.</p>
                </div>
                <button
                    type="button"
                    onClick={() => setShowDelete(true)}
                    className="min-h-11 shrink-0 rounded-lg px-4 text-sm font-medium transition-colors hover:bg-red-400/10"
                    style={{ color: 'var(--danger-text)', border: '1px solid color-mix(in srgb, var(--danger-text) 40%, transparent)' }}
                >
                    Excluir dados
                </button>
            </div>

            {showDelete && (
                <DeleteModal
                    nome={cliente.nome}
                    onConfirm={handleDelete}
                    onCancel={() => setShowDelete(false)}
                />
            )}

            {deleting && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/30 backdrop-blur-xs">
                    <div className="glass rounded-2xl p-6" style={{ border: '1px solid var(--border-strong)' }}>
                        <svg className="mx-auto h-6 w-6 animate-spin" fill="none" viewBox="0 0 24 24" style={{ color: 'var(--accent)' }}>
                            <circle className="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" strokeWidth="4" />
                            <path className="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" />
                        </svg>
                        <p className="mt-3 text-sm" style={{ color: 'var(--text-3)' }}>Excluindo…</p>
                    </div>
                </div>
            )}
        </AppLayout>
    );
}
