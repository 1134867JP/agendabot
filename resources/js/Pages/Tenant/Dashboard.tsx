import { Head, Link, router } from '@inertiajs/react';
import { Fragment, useEffect, useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import { PageProps, Tenant } from '@/types';
import { usaProfissionais } from '@/lib/tenantNav';
import { linkWhatsApp } from '@/lib/telefone';
import DivulgarAgendamento from '@/Components/DivulgarAgendamento';
import { useConfirm } from '@/hooks/useConfirm';
import { MetricasRetorno } from '@/Components/MetricasRetorno';
import NotificacoesCelular from '@/Components/NotificacoesCelular';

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

function formatBrl(value: number) {
    return value.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
}

function dataDeHoje() {
    const texto = new Date().toLocaleDateString('pt-BR', { weekday: 'long', day: 'numeric', month: 'long' });
    // "terça-feira, 8 de dezembro" vira "Terça, 8 de dezembro": cabe numa linha no celular.
    const curto = texto.replace('-feira', '');
    return curto.charAt(0).toUpperCase() + curto.slice(1);
}

function horaAgora() {
    return new Date().toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
}

/** Próximo atendimento ainda não encerrado: é o que recebe destaque na lista. */
function idDoProximo(agenda: AtendimentoHoje[]): number | null {
    return agenda.find(item => !item.ja_passou && item.status !== 'concluido')?.id ?? null;
}

/** Situação escrita ao lado do horário, como se anotaria no caderno. */
function Anotacao({ item }: { item: AtendimentoHoje }) {
    const tom = (cor: string, texto: string, titulo?: string) => (
        <span className="text-xs font-medium" style={{ color: cor }} title={titulo}>{texto}</span>
    );
    if (item.no_show) return tom('var(--danger-text)', 'Faltou');
    if (item.status === 'concluido') return tom('var(--jade)', 'Atendido');
    if (item.ja_passou) return tom('var(--amber-text)', 'Falta dar baixa');
    if (item.ja_comecou) return null;
    switch (item.confirmacao) {
        case 'confirmou':
            return tom('var(--jade)', 'Confirmou');
        case 'avisou_que_nao_vem':
            return tom('var(--danger-text)', 'Avisou que não vem');
        case 'sem_confirmacao':
            return tom('var(--amber-text)', 'Não respondeu o lembrete');
        case 'nao_recebe_lembretes':
            return tom('var(--text-3)', 'Não recebe lembretes', 'O cliente pediu para não receber lembretes automáticos');
        default:
            return null;
    }
}

/** Linha vermelha de caneta: onde o dia está agora. */
function LinhaAgora() {
    const [hora, setHora] = useState(horaAgora);
    useEffect(() => {
        const timer = window.setInterval(() => setHora(horaAgora()), 30000);
        return () => window.clearInterval(timer);
    }, []);

    return (
        <li className="relative flex items-center gap-2 py-1" aria-label={`Agora, ${hora}`}>
            <span className="w-16 shrink-0 text-right text-xs font-semibold tabular-nums" style={{ color: 'var(--caneta)' }}>{hora}</span>
            <span className="h-2 w-2 shrink-0 rounded-full" style={{ background: 'var(--caneta)' }} aria-hidden />
            <span className="h-[2px] flex-1 rounded-full" style={{ background: 'var(--caneta)' }} aria-hidden />
        </li>
    );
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
    const detalhe = item.servico && item.profissional
        ? `${item.servico}, com ${item.profissional}`
        : item.servico ?? (item.profissional ? `Com ${item.profissional}` : null);
    const pedeAcao = !encerrado && item.ja_comecou;
    const apagado = encerrado || (item.ja_passou && !pedeAcao);

    return (
        <li className="flex gap-3 py-3.5" style={{ borderTop: '1px solid var(--border)' }}>
            <div className="w-16 shrink-0 text-right">
                <p
                    className={`font-titulo leading-none tabular-nums ${destaque ? 'text-[20px]' : 'text-[17px]'}`}
                    style={{ color: apagado ? 'var(--text-3)' : 'var(--text-1)' }}
                >
                    {item.hora_inicio}
                </p>
                <p className="mt-1 text-[11px] tabular-nums" style={{ color: 'var(--text-3)' }}>até {item.hora_fim}</p>
            </div>

            <div className="min-w-0 flex-1">
                <div className="flex items-start justify-between gap-3">
                    <div className="min-w-0">
                        <p
                            className={`truncate ${destaque ? 'font-titulo text-[19px] leading-6' : 'text-[15px] font-medium leading-5'}`}
                            style={{ color: apagado ? 'var(--text-2)' : 'var(--text-1)' }}
                        >
                            {item.cliente_nome}
                        </p>
                        {detalhe && <p className="mt-0.5 truncate text-[13px]" style={{ color: 'var(--text-3)' }}>{detalhe}</p>}
                        <div className="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1">
                            <Anotacao item={item} />
                            {item.status === 'concluido' && !item.no_show && (
                                <button type="button" onClick={onFaltou} disabled={ocupado} className="text-xs underline underline-offset-2" style={{ color: 'var(--text-3)' }}>
                                    Não veio?
                                </button>
                            )}
                        </div>
                    </div>

                    {whatsapp && !encerrado && (
                        <a
                            href={whatsapp}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="-mr-2 flex h-10 w-10 shrink-0 items-center justify-center rounded-full transition-colors hover:bg-(--bg-surface-2)"
                            style={{ color: 'var(--text-2)' }}
                            title={`Abrir conversa com ${item.cliente_nome} no WhatsApp`}
                            aria-label={`Abrir conversa com ${item.cliente_nome} no WhatsApp`}
                        >
                            <Icon path={ICONES.whatsapp} size={18} />
                        </a>
                    )}
                </div>

                {pedeAcao && (
                    <div className="mt-3 flex gap-2">
                        <button type="button" onClick={onConcluir} disabled={ocupado} className="btn-primary min-h-10 flex-1 justify-center px-4 text-[13px] sm:flex-none">
                            <Icon path={ICONES.check} size={15} /> Atendido
                        </button>
                        <button type="button" onClick={onFaltou} disabled={ocupado} className="btn-secondary min-h-10 flex-1 justify-center px-4 text-[13px] sm:flex-none">
                            Faltou
                        </button>
                    </div>
                )}
            </div>
        </li>
    );
}

/** Linha do resumo do mês: rótulo à esquerda, número alinhado à direita. */
function LinhaResumo({ rotulo, valor, detalhe, href }: { rotulo: string; valor: string; detalhe?: string; href?: string }) {
    const conteudo = (
        <>
            <span className="min-w-0">
                <span className="block text-[14px] text-primary">{rotulo}</span>
                {detalhe && <span className="block text-xs" style={{ color: 'var(--text-3)' }}>{detalhe}</span>}
            </span>
            <span className="font-titulo shrink-0 text-[17px] tabular-nums text-primary">{valor}</span>
        </>
    );
    const classe = 'flex items-center justify-between gap-4 py-3';
    return (
        <li style={{ borderTop: '1px solid var(--border)' }}>
            {href
                ? <Link href={href} className={`${classe} transition-opacity hover:opacity-80`}>{conteudo}</Link>
                : <div className={classe}>{conteudo}</div>}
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
        { done: setup_completo.bot_config, label: 'Configure o atendimento', description: modoAgendamento ? 'Personalize como o bot conversa e agenda.' : 'Personalize como o bot coleta dados e transfere.', href: route('tenant.configuracoes.assistente') },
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

    const mes = metricas_retorno?.mes.rotulo.split(' ')[0];
    const tituloMes = mes ? `${mes.charAt(0).toUpperCase()}${mes.slice(1)} até agora` : 'Este mês';
    const percentual = (valor: number | null) => valor === null ? '—' : `${valor.toLocaleString('pt-BR', { maximumFractionDigits: 1 })}%`;

    const resumo = modoAgendamento
        ? [
            { rotulo: 'Atendimentos nesta semana', valor: String(stats.agendamentos_semana), href: route('tenant.agenda') },
            { rotulo: 'Receita no mês', valor: formatBrl(Number(stats.receita_mes)), detalhe: 'Valor dos atendimentos marcados', href: hrefRelatorios },
            { rotulo: 'Marcados pelo WhatsApp', valor: String(stats.bot_agendamentos_mes), detalhe: 'Agendamentos que o bot fez sozinho', href: hrefRelatorios },
            ...(metricas_retorno ? [
                {
                    rotulo: 'Faltas',
                    valor: percentual(metricas_retorno.faltas.taxa),
                    detalhe: metricas_retorno.faltas.taxa === null ? 'Sem dados ainda' : `${metricas_retorno.faltas.quantidade} de ${metricas_retorno.faltas.base} não vieram`,
                },
                {
                    rotulo: 'Confirmaram o lembrete',
                    valor: percentual(metricas_retorno.confirmacao.taxa),
                    detalhe: metricas_retorno.confirmacao.taxa === null ? 'Sem dados ainda' : `${metricas_retorno.confirmacao.quantidade} de ${metricas_retorno.confirmacao.base} lembretes`,
                },
                ...(metricas_retorno.reaproveitados.quantidade !== null ? [{
                    rotulo: 'Horários reaproveitados',
                    valor: String(metricas_retorno.reaproveitados.quantidade),
                    detalhe: metricas_retorno.receita_recuperada.valor
                        ? `${formatBrl(metricas_retorno.receita_recuperada.valor)} recuperados de cancelamentos`
                        : `De ${metricas_retorno.reaproveitados.cancelados} cancelados`,
                }] : []),
            ] : []),
        ]
        : [
            { rotulo: 'Aguardando a equipe', valor: String(stats.conversas_aguardando), detalhe: 'Conversas que o bot transferiu', href: route('tenant.conversas.index', { status_v2: 'aguardando_humano' }) },
            { rotulo: 'Não lidas', valor: String(stats.conversas_nao_lidas), href: route('tenant.conversas.index') },
            { rotulo: 'Clientes', valor: String(stats.clientes_total), href: route('tenant.clientes.index') },
        ];

    // Resumo do dia em uma frase, no lugar de números soltos.
    const resumoDoDia = agenda_hoje.length === 0
        ? 'Nenhum horário marcado hoje.'
        : restantes === 0
            ? `Dia encerrado: ${agenda_hoje.length} ${agenda_hoje.length === 1 ? 'atendimento' : 'atendimentos'}.`
            : `${restantes} ${restantes === 1 ? 'atendimento pela frente' : 'atendimentos pela frente'}${previstoHoje > 0 ? ` e ${formatBrl(previstoHoje)} previstos` : ''}.`;

    // A linha do "agora" entra antes do primeiro atendimento que ainda não começou.
    const indiceAgora = (() => {
        const i = agenda_hoje.findIndex(item => !item.ja_comecou);
        return i === -1 ? agenda_hoje.length : i;
    })();

    return (
        <AppLayout>
            <Head title="Hoje" />
            {confirmModal}

            <div className="mx-auto max-w-3xl space-y-8 lg:mx-0">
                <header>
                    <h1 className="font-titulo text-[28px] leading-tight text-primary sm:text-[32px]">{dataDeHoje()}</h1>
                    {modoAgendamento && <p className="mt-1 text-[15px]" style={{ color: 'var(--text-2)' }}>{resumoDoDia}</p>}
                    <div className="mt-4 flex flex-wrap items-center gap-x-5 gap-y-2">
                        {modoAgendamento && (
                            <Link href={route('tenant.agendamentos.index', { novo: 1 })} className="btn-primary min-h-11 px-5">
                                <Icon path={ICONES.mais} size={16} /> Novo agendamento
                            </Link>
                        )}
                        {modoAgendamento && (
                            <Link href={route('tenant.agenda')} className="text-sm font-medium underline-offset-4 hover:underline" style={{ color: 'var(--accent)' }}>
                                Abrir agenda
                            </Link>
                        )}
                        <Link href={route('tenant.bot.simulador')} className="text-sm font-medium underline-offset-4 hover:underline" style={{ color: 'var(--accent)' }}>
                            Testar o bot
                        </Link>
                    </div>
                </header>

                {modoAgendamento && <NotificacoesCelular variante="cartao" />}

                {pendencias.length > 0 && (
                    <section className="space-y-3" aria-label="Precisa da sua atenção">
                        {pendencias.map(item => {
                            const cor = item.tone === 'danger' ? 'var(--danger-text)' : item.tone === 'warning' ? 'var(--amber-text)' : 'var(--accent)';
                            return (
                                <Link
                                    key={item.id}
                                    href={item.href}
                                    className="pressable flex items-center gap-3 rounded-2xl px-4 py-3.5"
                                    style={{ background: `color-mix(in srgb, ${cor} 11%, var(--bg-surface))`, border: `1px solid color-mix(in srgb, ${cor} 28%, transparent)` }}
                                >
                                    <span className="min-w-0 flex-1">
                                        <span className="block text-[15px] font-semibold text-primary">{item.title}</span>
                                        <span className="mt-0.5 block text-[13px]" style={{ color: 'var(--text-2)' }}>{item.description}</span>
                                        <span className="mt-1.5 block text-[13px] font-semibold" style={{ color: cor }}>{item.action}</span>
                                    </span>
                                    <svg aria-hidden width={18} height={18} viewBox="0 0 24 24" fill="none" stroke={cor} strokeWidth={2} strokeLinecap="round" strokeLinejoin="round" className="shrink-0"><path d="m9 6 6 6-6 6" /></svg>
                                </Link>
                            );
                        })}
                    </section>
                )}

                {mostrarChecklistCompleto && (
                    <section aria-labelledby="checklist-titulo">
                        <h2 id="checklist-titulo" className="font-titulo text-lg text-primary">Falta pouco para o bot agendar sozinho</h2>
                        <p className="mt-0.5 text-[13px]" style={{ color: 'var(--text-3)' }}>{concluidos} de {setupItems.length} passos feitos.</p>
                        <ol className="mt-3">
                            {setupItems.map((item, index) => (
                                <li key={item.label} style={{ borderTop: '1px solid var(--border)' }}>
                                    <Link href={item.href} className="flex items-start gap-3 py-3 transition-opacity hover:opacity-85">
                                        <span
                                            className="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs font-semibold"
                                            style={item.done
                                                ? { background: 'var(--accent)', color: 'var(--accent-contrast)' }
                                                : { border: '1.5px solid var(--border-strong)', color: 'var(--text-2)' }}
                                        >
                                            {item.done ? <Icon path={ICONES.check} size={13} /> : index + 1}
                                        </span>
                                        <span>
                                            <span className={`block text-[15px] font-medium ${item.done ? 'line-through decoration-1' : ''}`} style={{ color: item.done ? 'var(--text-3)' : 'var(--text-1)' }}>{item.label}</span>
                                            {!item.done && <span className="mt-0.5 block text-[13px]" style={{ color: 'var(--text-3)' }}>{item.description}</span>}
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ol>
                    </section>
                )}

                {!mostrarChecklistCompleto && pendentesFaixa.length > 0 && (
                    <p className="text-[13px]" style={{ color: 'var(--text-3)' }}>
                        {pendentesFaixa.length === 1 ? 'Falta um passo na configuração: ' : 'Faltam alguns passos na configuração: '}
                        {pendentesFaixa.map((item, i) => (
                            <span key={item.label}>
                                {i > 0 && ', '}
                                <Link href={item.href} className="font-semibold underline underline-offset-4" style={{ color: 'var(--accent)' }}>{item.label.toLowerCase()}</Link>
                            </span>
                        ))}
                        .
                    </p>
                )}

                {modoAgendamento && (
                    <section id="atendimentos-de-hoje" className="scroll-mt-4" aria-label="Atendimentos de hoje">
                        {agenda_hoje.length === 0 ? (
                            <div className="py-6" style={{ borderTop: '1px solid var(--border)', borderBottom: '1px solid var(--border)' }}>
                                <p className="text-[15px] font-medium text-primary">A agenda de hoje está livre.</p>
                                <p className="mt-1 text-[13px]" style={{ color: 'var(--text-3)' }}>Quando um cliente marcar pelo WhatsApp, o horário aparece aqui.</p>
                            </div>
                        ) : (
                            <ol style={{ borderBottom: '1px solid var(--border)' }}>
                                {agenda_hoje.map((item, i) => (
                                    <Fragment key={item.id}>
                                        {i === indiceAgora && <LinhaAgora />}
                                        <LinhaAtendimento
                                            item={item}
                                            destaque={item.id === proximoId}
                                            ocupado={ocupadoId === item.id}
                                            onConcluir={() => concluir(item)}
                                            onFaltou={() => marcarFalta(item)}
                                        />
                                    </Fragment>
                                ))}
                                {indiceAgora === agenda_hoje.length && <LinhaAgora />}
                            </ol>
                        )}
                    </section>
                )}

                <section aria-labelledby="resumo-titulo">
                    <div className="flex items-baseline justify-between gap-4">
                        <h2 id="resumo-titulo" className="font-titulo text-lg text-primary">{modoAgendamento ? tituloMes : 'Atendimento'}</h2>
                        {modoAgendamento && pode_ver_desempenho && metricas_retorno && (
                            <Link href={hrefRelatorios} className="text-[13px] font-medium underline-offset-4 hover:underline" style={{ color: 'var(--accent)' }}>
                                Ver desempenho
                            </Link>
                        )}
                    </div>
                    <ul className="mt-2" style={{ borderBottom: '1px solid var(--border)' }}>
                        {resumo.map(linha => <LinhaResumo key={linha.rotulo} {...linha} />)}
                    </ul>
                </section>

                {divulgacao && modoAgendamento && !mostrarChecklistCompleto && (
                    <DivulgarAgendamento url={divulgacao.url} nomeNegocio={tenant.nome} />
                )}

                {modoAgendamento && stats.bot_taxa > 0 && (
                    <p className="text-[13px] leading-relaxed" style={{ color: 'var(--text-3)' }}>
                        {subscription?.status === 'trial' ? (
                            <>Durante o teste grátis, os agendamentos feitos pelo bot não são cobrados. Depois, a taxa é de <strong style={{ color: 'var(--text-2)' }}>{formatBrl(stats.bot_taxa)}</strong> por agendamento.</>
                        ) : (
                            <>Taxa do bot neste mês: <strong style={{ color: 'var(--text-2)' }}>{formatBrl(stats.bot_estimativa)}</strong> ({stats.bot_estimativa_agendamentos} {stats.bot_estimativa_agendamentos === 1 ? 'agendamento' : 'agendamentos'} × {formatBrl(stats.bot_taxa)}), cobrada no início do próximo mês.</>
                        )}
                        {ultima_cobranca_bot && (
                            <> A última cobrança ({ultima_cobranca_bot.periodo}) foi de {formatBrl(Number(ultima_cobranca_bot.valor_total))}, {STATUS_COBRANCA[ultima_cobranca_bot.status] ?? ultima_cobranca_bot.status}.</>
                        )}
                    </p>
                )}
            </div>
        </AppLayout>
    );
}
