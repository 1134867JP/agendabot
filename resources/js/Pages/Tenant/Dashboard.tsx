import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import { PageProps, Tenant } from '@/types';
import { usaProfissionais } from '@/lib/tenantNav';
import { linkWhatsApp } from '@/lib/telefone';
import DivulgarAgendamento from '@/Components/DivulgarAgendamento';
import { useConfirm } from '@/hooks/useConfirm';
import { MetricasRetorno, RetornoDoMesResumo } from '@/Components/MetricasRetorno';
import NumeroAnimado from '@/Components/UI/NumeroAnimado';

interface Stats {
    agendamentos_hoje: number;
    agendamentos_semana: number;
    receita_mes: number;
    whatsapp_conectado: boolean;
    bot_agendamentos_mes: number;
    bot_taxa: number;
    bot_estimativa: number;
    bot_estimativa_agendamentos: number;
    conversas_aguardando: number;
    conversas_nao_lidas: number;
    clientes_total: number;
}

interface SetupCompleto {
    profissionais: boolean;
    servicos: boolean;
    recursos: boolean;
    whatsapp: boolean;
    bot_config: boolean;
    horario: boolean;
}

interface Pendencia {
    id: string;
    tone: 'danger' | 'warning' | 'neutral';
    title: string;
    description: string;
    action: string;
    href: string;
}

interface UltimaCobranca {
    periodo: string;
    quantidade_agendamentos: number;
    valor_total: string;
    status: 'pendente' | 'pago' | 'vencido' | 'falhou' | 'isento' | 'dispensado';
}

const STATUS_COBRANCA: Record<UltimaCobranca['status'], string> = {
    pendente: 'aguardando pagamento',
    pago: 'paga',
    vencido: 'vencida',
    falhou: 'em processamento',
    isento: 'isenta',
    dispensado: 'não cobrada (abaixo do valor mínimo)',
};

interface AtendimentoHoje {
    id: number;
    hora_inicio: string;
    hora_fim: string;
    ja_comecou: boolean;
    ja_passou: boolean;
    cliente_nome: string;
    cliente_telefone: string | null;
    servico: string | null;
    profissional: string | null;
    valor_total: string | number | null;
    status: 'agendado' | 'confirmado' | 'concluido' | 'cancelado';
    no_show: boolean;
    confirmacao: 'confirmou' | 'avisou_que_nao_vem' | 'nao_recebe_lembretes' | 'sem_confirmacao' | null;
}

interface Props extends PageProps {
    tenant: Tenant;
    stats: Stats;
    pendencias: Pendencia[];
    agenda_hoje: AtendimentoHoje[];
    setup_completo: SetupCompleto;
    ultima_cobranca_bot: UltimaCobranca | null;
    metricas_retorno: MetricasRetorno | null;
    pode_ver_desempenho: boolean;
    divulgacao: { url: string } | null;
}

const Icon = ({ path, size = 16 }: { path: string; size?: number }) => (
    <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" aria-hidden>
        <path d={path} />
    </svg>
);

const ICONES = {
    check: 'M5 12l4 4L19 6',
    x: 'M18 6L6 18M6 6l12 12',
    calendario: 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z',
    mais: 'M12 5v14M5 12h14',
    whatsapp: 'M21 11.5a8.38 8.38 0 01-.9 3.8 8.5 8.5 0 01-7.6 4.7 8.38 8.38 0 01-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 01-.9-3.8 8.5 8.5 0 014.7-7.6 8.38 8.38 0 013.8-.9h.5a8.48 8.48 0 018 8v.5z',
};

function StatCard({ label, value, sub, href, largo }: { label: string; value: string | number; sub: string; href: string; largo?: boolean }) {
    return (
        <Link href={href} className={`card-hover flex min-w-0 flex-col justify-between gap-2 p-3 sm:p-4 ${largo ? 'col-span-2 sm:col-span-1' : ''}`}>
            <p className="text-[10px] font-semibold uppercase tracking-widest" style={{ color: 'var(--text-3)' }}>{label}</p>
            <div>
                <p className="truncate text-lg font-semibold leading-none text-primary sm:text-2xl">
                    {typeof value === 'number' ? <NumeroAnimado valor={value} /> : value}
                </p>
                <p className="mt-1 hidden text-xs sm:block" style={{ color: 'var(--text-3)' }}>{sub}</p>
            </div>
        </Link>
    );
}

function formatBrl(value: number) {
    return value.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
}

function dataDeHoje() {
    const texto = new Date().toLocaleDateString('pt-BR', { weekday: 'long', day: 'numeric', month: 'long' });
    return texto.charAt(0).toUpperCase() + texto.slice(1);
}

/** Próximo atendimento ainda não encerrado: é o que recebe destaque na lista. */
function idDoProximo(agenda: AtendimentoHoje[]): number | null {
    return agenda.find(item => !item.ja_passou && item.status !== 'concluido')?.id ?? null;
}

function SituacaoBadge({ item }: { item: AtendimentoHoje }) {
    if (item.no_show) return <span className="badge badge-red">Faltou</span>;
    if (item.status === 'concluido') return <span className="badge badge-green">Atendido</span>;
    if (item.ja_passou) return <span className="badge badge-amber">Aguardando baixa</span>;
    return null;
}

/** Resposta do cliente ao lembrete; some quando o atendimento já começou ou foi encerrado. */
function ConfirmacaoBadge({ item }: { item: AtendimentoHoje }) {
    if (item.ja_comecou || item.status === 'concluido' || item.no_show) return null;
    switch (item.confirmacao) {
        case 'confirmou':
            return <span className="badge badge-green">Confirmou</span>;
        case 'avisou_que_nao_vem':
            return <span className="badge badge-red">Avisou que não vem</span>;
        case 'sem_confirmacao':
            return <span className="badge badge-amber" title="Recebeu o lembrete e não respondeu">Sem confirmação</span>;
        case 'nao_recebe_lembretes':
            return <span className="badge badge-gray" title="O cliente pediu para não receber lembretes automáticos">Não recebe lembretes</span>;
        default:
            return null;
    }
}

function LinhaAtendimento({
    item,
    destaque,
    ocupado,
    onConcluir,
    onFaltou,
}: {
    item: AtendimentoHoje;
    destaque: boolean;
    ocupado: boolean;
    onConcluir: () => void;
    onFaltou: () => void;
}) {
    const encerrado = item.status === 'concluido' || item.no_show;
    const whatsapp = linkWhatsApp(item.cliente_telefone);
    const detalhe = [item.servico, item.profissional].filter(Boolean).join(' · ');

    const pedeAcao = !encerrado && item.ja_comecou;

    return (
        <li
            className="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3 sm:flex-nowrap sm:px-5"
            style={{
                borderBottom: '1px solid var(--border)',
                background: destaque ? 'var(--jade-light)' : undefined,
                opacity: encerrado ? 0.6 : 1,
            }}
        >
            <div className="w-14 shrink-0 whitespace-nowrap text-right">
                <p className="text-base font-semibold leading-tight text-primary">{item.hora_inicio}</p>
                <p className="text-[11px]" style={{ color: 'var(--text-3)' }}>até {item.hora_fim}</p>
            </div>
            <div className="min-w-0 flex-1">
                <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <p className="truncate text-sm font-medium text-primary">{item.cliente_nome}</p>
                    {destaque && <span className="badge badge-brand">Próximo</span>}
                    <SituacaoBadge item={item} />
                    <ConfirmacaoBadge item={item} />
                </div>
                {detalhe && <p className="truncate text-xs" style={{ color: 'var(--text-3)' }}>{detalhe}</p>}
            </div>

            <div className="flex shrink-0 items-center gap-3">
                {item.status === 'concluido' && !item.no_show && (
                    <button type="button" onClick={onFaltou} disabled={ocupado} className="text-xs underline-offset-2 hover:underline" style={{ color: 'var(--text-3)' }}>
                        Não veio?
                    </button>
                )}
                {whatsapp && (
                    <a
                        href={whatsapp}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="btn-secondary h-10 w-10 justify-center p-0"
                        title={`Abrir conversa com ${item.cliente_nome} no WhatsApp`}
                        aria-label={`Abrir conversa com ${item.cliente_nome} no WhatsApp`}
                    >
                        <Icon path={ICONES.whatsapp} />
                    </a>
                )}
            </div>

            {pedeAcao && (
                <div className="order-last flex w-full gap-2 pl-18 sm:order-none sm:w-auto sm:shrink-0 sm:pl-0">
                    <button type="button" onClick={onFaltou} disabled={ocupado} className="btn-secondary min-h-10 flex-1 justify-center px-3 text-xs sm:flex-none">
                        <Icon path={ICONES.x} size={14} /> Faltou
                    </button>
                    <button type="button" onClick={onConcluir} disabled={ocupado} className="btn-primary min-h-10 flex-1 justify-center px-3 text-xs sm:flex-none">
                        <Icon path={ICONES.check} size={14} /> Atendido
                    </button>
                </div>
            )}
        </li>
    );
}

export default function TenantDashboard({
    tenant,
    stats,
    pendencias,
    agenda_hoje,
    setup_completo,
    ultima_cobranca_bot,
    metricas_retorno,
    pode_ver_desempenho,
    divulgacao,
    subscription,
}: Props) {
    const { confirm, modal: confirmModal } = useConfirm();
    const [ocupadoId, setOcupadoId] = useState<number | null>(null);

    const modoAgendamento = (tenant.modo_bot ?? 'agendamento') === 'agendamento';
    const comProfissionais = usaProfissionais(tenant.tipo_servico);
    const possuiRelatorios = tenant.plano === 'pro' || tenant.plano === 'business' || Boolean(subscription?.isento_cobranca);
    const hrefRelatorios = possuiRelatorios ? route('tenant.analytics') : route('tenant.renovar');

    const catalogoItems = modoAgendamento
        ? comProfissionais
            ? [
                { done: setup_completo.profissionais && setup_completo.horario, label: 'Cadastre profissionais e horários', description: 'Defina quem atende e quando.', href: route('tenant.profissionais.index') },
                { done: setup_completo.servicos, label: 'Cadastre seus serviços', description: 'Informe duração e valor de cada atendimento.', href: route('tenant.servicos.index') },
            ]
            : [
                { done: setup_completo.recursos && setup_completo.horario, label: 'Cadastre recursos e horários', description: 'Configure quadras, salas ou outros espaços.', href: route('tenant.recursos.index') },
            ]
        : [];

    const setupItems = [
        { done: setup_completo.bot_config, label: 'Configure o atendimento', description: modoAgendamento ? 'Personalize como o bot conversa e agenda.' : 'Personalize como o bot coleta dados e transfere.', href: route('tenant.configuracoes.index') },
        ...catalogoItems,
        { done: setup_completo.whatsapp, label: 'Conecte o WhatsApp', description: 'Ative o canal usado pelos seus clientes.', href: route('tenant.whatsapp') },
    ];

    const pendentesSetup = setupItems.filter(item => !item.done);
    const concluidos = setupItems.length - pendentesSetup.length;
    // Conta nova vê o passo a passo completo; depois que a maior parte está feita,
    // basta uma faixa discreta com o que falta.
    const mostrarChecklistCompleto = pendentesSetup.length > 0 && concluidos < Math.ceil(setupItems.length / 2);
    // O aviso de WhatsApp desconectado já aparece nas pendências; não repetir na faixa.
    const pendentesFaixa = pendentesSetup.filter(item => !(item.href === route('tenant.whatsapp') && pendencias.some(p => p.id === 'whatsapp')));

    const proximoId = idDoProximo(agenda_hoje);
    const restantes = agenda_hoje.filter(item => item.status !== 'concluido' && !item.no_show).length;
    const previstoHoje = agenda_hoje
        .filter(item => !item.no_show)
        .reduce((total, item) => total + Number(item.valor_total ?? 0), 0);

    const executar = (id: number, rota: string) => {
        setOcupadoId(id);
        router.patch(route(rota, id), {}, { preserveScroll: true, onFinish: () => setOcupadoId(null) });
    };

    const concluir = (item: AtendimentoHoje) => executar(item.id, 'tenant.agendamentos.concluir');

    const marcarFalta = async (item: AtendimentoHoje) => {
        const ok = await confirm({
            title: 'Marcar falta',
            message: `Registrar que ${item.cliente_nome} não compareceu às ${item.hora_inicio}?`,
            confirmLabel: 'Marcar falta',
            variant: 'warning',
        });
        if (ok) executar(item.id, 'tenant.agendamentos.no-show');
    };

    const statsCards = modoAgendamento
        ? [
            { label: 'Esta semana', value: stats.agendamentos_semana, sub: 'atendimentos marcados', href: route('tenant.agenda') },
            // No celular o valor em reais ganha a linha inteira para não ser cortado.
            { label: 'Receita no mês', value: formatBrl(Number(stats.receita_mes)), sub: 'valor dos atendimentos', href: hrefRelatorios, largo: true },
            { label: 'Pelo WhatsApp', value: stats.bot_agendamentos_mes, sub: 'marcados pelo bot neste mês', href: hrefRelatorios },
        ]
        : [
            { label: 'Aguardando equipe', value: stats.conversas_aguardando, sub: 'transferências do bot', href: route('tenant.conversas.index', { status_v2: 'aguardando_humano' }) },
            { label: 'Não lidas', value: stats.conversas_nao_lidas, sub: 'novas mensagens', href: route('tenant.conversas.index') },
            { label: 'Clientes', value: stats.clientes_total, sub: 'contatos cadastrados', href: route('tenant.clientes.index') },
        ];

    return (
        <AppLayout
            title="Hoje"
            subtitle={dataDeHoje()}
            headerActions={
                <Link href={route('tenant.bot.simulador')} className="btn-secondary inline-flex min-h-10 text-xs">
                    Testar o bot
                </Link>
            }
        >
            <Head title="Hoje" />
            {confirmModal}

            <div className="space-y-6">
                {mostrarChecklistCompleto && (
                    <section className="card overflow-hidden">
                        <div className="p-4 sm:p-5" style={{ borderBottom: '1px solid var(--border)' }}>
                            <p className="text-sm font-semibold text-primary">Vamos deixar tudo pronto</p>
                            <p className="mt-0.5 text-xs" style={{ color: 'var(--text-3)' }}>
                                {concluidos} de {setupItems.length} passos feitos. Depois disso o bot já agenda sozinho.
                            </p>
                        </div>
                        <div className="grid md:grid-cols-2">
                            {setupItems.map((item, index) => (
                                <Link
                                    key={item.label}
                                    href={item.href}
                                    className="flex min-h-20 items-start gap-3 px-4 py-3.5 transition-colors hover:bg-(--bg-surface-2) sm:px-5"
                                    style={{ borderBottom: '1px solid var(--border)' }}
                                >
                                    <span
                                        className="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-xs font-semibold"
                                        style={{ background: item.done ? 'var(--jade-light)' : 'var(--bg-surface-2)', color: item.done ? 'var(--jade)' : 'var(--text-3)' }}
                                    >
                                        {item.done ? <Icon path={ICONES.check} size={14} /> : index + 1}
                                    </span>
                                    <span>
                                        <span className="block text-sm font-medium text-primary">{item.label}</span>
                                        <span className="mt-0.5 block text-xs" style={{ color: 'var(--text-3)' }}>{item.description}</span>
                                    </span>
                                </Link>
                            ))}
                        </div>
                    </section>
                )}

                {divulgacao && modoAgendamento && !mostrarChecklistCompleto && (
                    <DivulgarAgendamento url={divulgacao.url} nomeNegocio={tenant.nome} />
                )}

                {pendencias.length > 0 && (
                    <section className="grid gap-3 lg:grid-cols-2" aria-label="Precisa da sua atenção">
                        {pendencias.map(item => {
                            const colors = item.tone === 'danger'
                                ? { bg: 'rgba(239,68,68,.07)', border: 'rgba(239,68,68,.2)', color: 'var(--danger-text)' }
                                : item.tone === 'warning'
                                ? { bg: 'var(--amber-btn-bg)', border: 'var(--amber-btn-bdr)', color: 'var(--amber-text)' }
                                : { bg: 'var(--bg-surface)', border: 'var(--border)', color: 'var(--accent)' };
                            return (
                                <Link key={item.id} href={item.href} className="flex items-center justify-between gap-4 rounded-xl px-4 py-3 transition-all hover:brightness-110" style={{ background: colors.bg, border: '1px solid ' + colors.border }}>
                                    <div className="min-w-0">
                                        <p className="text-sm font-semibold text-primary">{item.title}</p>
                                        <p className="mt-0.5 text-xs" style={{ color: 'var(--text-3)' }}>{item.description}</p>
                                    </div>
                                    <span className="shrink-0 text-xs font-semibold" style={{ color: colors.color }}>{item.action} →</span>
                                </Link>
                            );
                        })}
                    </section>
                )}

                {!mostrarChecklistCompleto && pendentesFaixa.length > 0 && (
                    <div className="flex flex-col gap-2 rounded-xl px-4 py-3 sm:flex-row sm:items-center sm:justify-between" style={{ background: 'var(--bg-surface)', border: '1px dashed var(--border)' }}>
                        <p className="text-xs" style={{ color: 'var(--text-3)' }}>
                            {pendentesFaixa.length === 1 ? 'Falta 1 passo para terminar a configuração:' : `Faltam ${pendentesFaixa.length} passos para terminar a configuração:`}
                        </p>
                        <div className="flex flex-wrap gap-2">
                            {pendentesFaixa.map(item => (
                                <Link key={item.label} href={item.href} className="text-xs font-semibold" style={{ color: 'var(--accent)' }}>
                                    {item.label} →
                                </Link>
                            ))}
                        </div>
                    </div>
                )}

                {modoAgendamento && (
                    <section id="atendimentos-de-hoje" className="card scroll-mt-4 overflow-hidden">
                        <div className="flex flex-col gap-3 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-5" style={{ borderBottom: '1px solid var(--border)' }}>
                            <div>
                                <h2 className="text-base font-semibold text-primary">Atendimentos de hoje</h2>
                                <p className="mt-0.5 text-xs" style={{ color: 'var(--text-3)' }}>
                                    {agenda_hoje.length === 0
                                        ? 'Nenhum horário marcado'
                                        : `${agenda_hoje.length} no total · ${restantes} pela frente · ${formatBrl(previstoHoje)} previstos`}
                                </p>
                            </div>
                            <div className="grid grid-cols-2 gap-2 sm:flex">
                                <Link href={route('tenant.agenda')} className="btn-secondary min-h-10 justify-center text-xs">
                                    <Icon path={ICONES.calendario} size={14} /> Ver agenda
                                </Link>
                                <Link href={route('tenant.agendamentos.index', { novo: 1 })} className="btn-primary min-h-10 justify-center text-xs">
                                    <Icon path={ICONES.mais} size={14} /> <span>Novo<span className="hidden sm:inline"> agendamento</span></span>
                                </Link>
                            </div>
                        </div>

                        {agenda_hoje.length === 0 ? (
                            <div className="flex flex-col items-center gap-2 px-4 py-10 text-center">
                                <span className="flex h-11 w-11 items-center justify-center rounded-xl" style={{ background: 'var(--bg-surface-2)', color: 'var(--text-3)' }}>
                                    <Icon path={ICONES.calendario} />
                                </span>
                                <p className="text-sm font-medium text-primary">Agenda livre hoje</p>
                                <p className="text-xs" style={{ color: 'var(--text-3)' }}>Os horários marcados pelo WhatsApp aparecem aqui automaticamente.</p>
                            </div>
                        ) : (
                            <ul className="anim-list">
                                {agenda_hoje.map(item => (
                                    <LinhaAtendimento
                                        key={item.id}
                                        item={item}
                                        destaque={item.id === proximoId}
                                        ocupado={ocupadoId === item.id}
                                        onConcluir={() => concluir(item)}
                                        onFaltou={() => marcarFalta(item)}
                                    />
                                ))}
                            </ul>
                        )}
                    </section>
                )}

                <div className={modoAgendamento ? 'grid grid-flow-row-dense grid-cols-2 gap-2 sm:grid-cols-3 sm:gap-3' : 'grid grid-cols-3 gap-2 sm:gap-3'}>
                    {statsCards.map(card => <StatCard key={card.label} {...card} />)}
                </div>

                {metricas_retorno && (
                    <RetornoDoMesResumo metricas={metricas_retorno} hrefDesempenho={pode_ver_desempenho ? hrefRelatorios : null} />
                )}

                {modoAgendamento && stats.bot_taxa > 0 && (
                    <section className="rounded-xl p-4 text-xs sm:p-5" style={{ background: 'var(--bg-surface)', border: '1px solid var(--border)', color: 'var(--text-3)' }}>
                        {subscription?.status === 'trial' ? (
                            <>Durante o teste grátis, os agendamentos feitos pelo bot não são cobrados. Depois, a taxa é de <strong style={{ color: 'var(--text-2)' }}>{formatBrl(stats.bot_taxa)}</strong> por agendamento.</>
                        ) : (
                            <>Taxa do bot neste mês: <strong style={{ color: 'var(--text-2)' }}>{formatBrl(stats.bot_estimativa)}</strong> ({stats.bot_estimativa_agendamentos} {stats.bot_estimativa_agendamentos === 1 ? 'agendamento' : 'agendamentos'} × {formatBrl(stats.bot_taxa)}), cobrada no início do próximo mês.</>
                        )}
                        {ultima_cobranca_bot && (
                            <> · Última cobrança ({ultima_cobranca_bot.periodo}): {formatBrl(Number(ultima_cobranca_bot.valor_total))} ({STATUS_COBRANCA[ultima_cobranca_bot.status] ?? ultima_cobranca_bot.status})</>
                        )}
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
