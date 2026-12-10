import { Head, router } from '@inertiajs/react';
import { useState, useEffect, useCallback, useMemo } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import AgendaViewTabs from '@/Components/AgendaViewTabs';
import { PageProps, Recurso, Tenant } from '@/types';
import { corDaEquipe } from '@/lib/coresEquipe';
import { useMidia } from '@/hooks/useMidia';
import { AgendamentoCalendario, EntidadeAgenda, Expediente, ServicoAgenda } from '@/Components/Agenda/tipos';
import { ALL_PROFESSIONALS_ID, FAIXA_PADRAO, Faixa, FaixaContext, addDays, getDateSP, getMinutosSP, horariosLivres, minutoFim, professionalColor, startOfWeek, toISO } from '@/Components/Agenda/utils';
import { DayByProfessionalGrid, WeekGrid } from '@/Components/Agenda/Grades';
import { DayTimeline } from '@/Components/Agenda/DayTimeline';
import { DetalheModal } from '@/Components/Agenda/DetalheModal';
import { CabecalhoCelular } from '@/Components/Agenda/CabecalhoCelular';
import { PainelLateral } from '@/Components/Agenda/PainelLateral';
import { BarraFerramentas, VisaoAgenda } from '@/Components/Agenda/BarraFerramentas';
import { AgendaVazia } from '@/Components/Agenda/AgendaVazia';
import { NovoAgendamentoModal } from '@/Components/Agenda/NovoAgendamentoModal';
import { useNovoAgendamento } from '@/Components/Agenda/useNovoAgendamento';
import { DetalheBloqueioModal, NovoBloqueioModal } from '@/Components/Agenda/BloqueioModais';
import { useBloqueio } from '@/Components/Agenda/useBloqueio';

interface Props extends PageProps {
    tenant: Tenant;
    agenda: { profissional: string; profissionais: string; recurso: string; recursos: string; modo: 'profissional' | 'recurso' | 'combinada' };
    recursos: Recurso[];
    profissionais: { id: number; nome: string }[];
    servicos: ServicoAgenda[];
    /** Horas mostradas no calendário (abertura/fechamento do estabelecimento com folga). */
    faixa_horaria?: Faixa;
    expediente?: Expediente[];
}

const CHAVE_VISAO = 'agendou:agenda-visao';

/**
 * Agenda do painel. Esta página só guarda o estado (dia, semana, filtro) e
 * junta as partes, que ficam em Components/Agenda:
 *   CabecalhoCelular + DayTimeline ........ celular
 *   PainelLateral + BarraFerramentas + Grades ... computador
 *   NovoAgendamentoModal / BloqueioModais / DetalheModal ... janelas
 */
export default function Agenda({ agenda, recursos, profissionais, servicos, faixa_horaria, expediente = [] }: Props) {
    const usaRecursos = agenda.modo === 'recurso';
    const entidades = useMemo<EntidadeAgenda[]>(() =>
        usaRecursos
            ? recursos.map(r => ({ id: r.id, nome: r.nome, tipo: 'recurso' as const, cor: corDaEquipe(r.id).accent }))
            : profissionais.map(p => ({ id: p.id, nome: p.nome, tipo: 'profissional' as const, cor: professionalColor(p.id).accent })),
    [profissionais, recursos, usaRecursos]);
    const temEntidades = entidades.length > 0;
    const temVisaoGeral = !usaRecursos && profissionais.length > 1;

    // Computador: "dia" mostra uma coluna por profissional (padrão com equipe);
    // "semana" mantém a grade semanal. A escolha fica salva no navegador.
    const [visaoDesktop, setVisaoDesktop] = useState<VisaoAgenda>(() => {
        const salva = typeof window !== 'undefined' ? window.localStorage.getItem(CHAVE_VISAO) : null;
        if (salva === 'dia' || salva === 'semana') return salva;
        return temVisaoGeral ? 'dia' : 'semana';
    });
    const escolherVisao = (visao: VisaoAgenda) => {
        setVisaoDesktop(visao);
        window.localStorage.setItem(CHAVE_VISAO, visao);
    };

    const [semana, setSemana]     = useState(() => startOfWeek(new Date()));
    const [diaAtivo, setDiaAtivo] = useState(() => new Date());
    const [calendarioMobileAberto, setCalendarioMobileAberto] = useState(false);
    // No celular a agenda rola a página inteira, como as outras telas. A tela
    // fixa com rolagem interna fica só para a grade no computador.
    const telaFixa = useMidia('(min-width: 1024px)');
    const [entidadeId, setEntidadeId] = useState<number>(() => temVisaoGeral ? ALL_PROFESSIONALS_ID : (entidades[0]?.id ?? 0));
    const [agendamentos, setAgs]  = useState<AgendamentoCalendario[]>([]);
    const [loading, setLoading]   = useState(false);
    const [detalhe, setDetalhe]   = useState<AgendamentoCalendario | null>(null);

    // Horas do expediente, ampliadas se algum horário marcado cair fora delas
    // (ex.: reserva às 22h numa quadra), para nada ficar escondido.
    const faixa = useMemo<Faixa>(() => {
        const base = faixa_horaria ?? FAIXA_PADRAO;
        let inicio = base.inicio;
        let fim = base.fim;
        for (const a of agendamentos) {
            inicio = Math.min(inicio, Math.floor(getMinutosSP(a.start) / 60));
            fim = Math.max(fim, Math.ceil(minutoFim(a) / 60));
        }
        return { inicio: Math.max(0, inicio), fim: Math.min(24, Math.max(fim, inicio + 1)) };
    }, [faixa_horaria, agendamentos]);

    const tipoEntidade = useMemo(
        () => entidades.find(e => e.id === entidadeId)?.tipo ?? (usaRecursos ? 'recurso' : 'profissional'),
        [entidades, entidadeId, usaRecursos],
    );

    // Vagas do dia para a lista do celular: da pessoa/espaço escolhido ou de todos.
    const livresDoDia = useMemo(() => {
        const alvo = entidadeId === ALL_PROFESSIONALS_ID ? entidades : entidades.filter(e => e.id === entidadeId);
        const duracoes = servicos.map(s => s.duracao_minutos).filter(d => d > 0);
        const duracaoMinima = duracoes.length > 0 ? Math.min(...duracoes) : 30;
        return horariosLivres(diaAtivo, alvo, expediente, agendamentos, duracaoMinima);
    }, [agendamentos, diaAtivo, entidadeId, entidades, expediente, servicos]);

    const dias = useMemo(() => Array.from({ length: 7 }, (_, i) => addDays(semana, i)), [semana]);

    const diasMarcados = useMemo(() => {
        const s = new Set<string>();
        agendamentos.filter(a => a.tipo !== 'intervalo').forEach(a => s.add(getDateSP(a.start)));
        return s;
    }, [agendamentos]);

    const carregar = useCallback(() => {
        if (entidades.length === 0) return;
        setLoading(true);
        const inicio = semana;
        const fim    = addDays(addDays(inicio, 6), 1);
        const param  = tipoEntidade === 'recurso'
            ? `recurso_id=${entidadeId}`
            : entidadeId === ALL_PROFESSIONALS_ID
                ? 'todos_profissionais=1'
                : `profissional_id=${entidadeId}`;
        fetch(
            route('tenant.agenda.disponibilidade') +
            `?${param}&data_inicio=${toISO(inicio)}&data_fim=${toISO(fim)}`,
            { headers: { 'X-Requested-With': 'XMLHttpRequest' } },
        )
            .then(r => r.json())
            .then(setAgs)
            .finally(() => setLoading(false));
    }, [entidadeId, entidades.length, tipoEntidade, semana]);

    useEffect(() => { carregar(); }, [carregar]);

    const nova = useNovoAgendamento({ servicos, profissionais, recursos, tipoEntidade, entidadeId, aoSalvar: carregar });
    const bloqueio = useBloqueio({ entidades, entidadeId, aoMudar: carregar });

    // ── Navegação ──────────────────────────────────────────────────────────
    const irPara = (d: Date) => { setDiaAtivo(d); setSemana(startOfWeek(d)); };
    const navegarDiaCelular = (d: Date) => { irPara(d); setCalendarioMobileAberto(false); };
    const irSemana = (delta: number) => { const s = addDays(semana, delta * 7); setSemana(s); setDiaAtivo(s); };
    const anteriorDesktop = () => (visaoDesktop === 'dia' ? irPara(addDays(diaAtivo, -1)) : irSemana(-1));
    const proximoDesktop = () => (visaoDesktop === 'dia' ? irPara(addDays(diaAtivo, 1)) : irSemana(1));

    /** Hora sugerida ao abrir pelo botão: hoje, a próxima meia hora; outro dia, 09:00. */
    const horaInicialReserva = () => {
        if (toISO(diaAtivo) !== getDateSP(new Date().toISOString())) return '09:00';

        const agora = getMinutosSP(new Date().toISOString());
        const proximoIntervalo = Math.ceil(agora / 30) * 30;
        const minutos = Math.min(Math.max(proximoIntervalo, faixa.inicio * 60), (faixa.fim - 1) * 60);

        return `${String(Math.floor(minutos / 60)).padStart(2, '0')}:${String(minutos % 60).padStart(2, '0')}`;
    };

    const abrirNovoNoDia = () => nova.abrir({ data: toISO(diaAtivo), hora: horaInicialReserva() });
    const abrirBloqueioNoDia = () => bloqueio.abrir(toISO(diaAtivo), horaInicialReserva());
    /** Horário vago clicado: já vem com o profissional da coluna, quando houver. */
    const abrirNovoNoHorario = (data: string, hora: string, entidade?: number) => nova.abrir({
        data,
        hora,
        profissionalId: tipoEntidade === 'profissional' ? entidade : undefined,
    });

    // O "+" da barra de baixo, na agenda, abre o agendamento no dia que está na tela.
    useEffect(() => {
        const abrir = () => { if (temEntidades) abrirNovoNoDia(); };
        window.addEventListener('agenda:novo', abrir);
        return () => window.removeEventListener('agenda:novo', abrir);
    });

    const abrirDetalhe = (evento: AgendamentoCalendario) => {
        // O almoço é configurado em Profissionais → Horários; aqui só aparece.
        if (evento.tipo === 'intervalo') return;
        if (evento.tipo === 'bloqueio') bloqueio.verDetalhe(evento);
        else setDetalhe(evento);
    };

    // ── Ações no agendamento aberto ────────────────────────────────────────
    const depoisDeMudar = { onSuccess: () => { setDetalhe(null); carregar(); } };
    const cancelar = (id: number, escopo: 'este' | 'serie' = 'este') =>
        router.patch(route('tenant.agendamentos.cancelar', id), { escopo }, depoisDeMudar);
    const concluir = (id: number) => router.patch(route('tenant.agendamentos.concluir', id), {}, depoisDeMudar);
    const marcarFalta = (id: number) => router.patch(route('tenant.agendamentos.no-show', id), {}, depoisDeMudar);
    const salvarEdicao = (id: number, dados: { cliente_nome: string; cliente_telefone: string; inicio: string; fim: string; status: string }) =>
        router.put(route('tenant.agendamentos.update', id), dados, depoisDeMudar);

    const periodo = () => {
        if (visaoDesktop === 'dia') {
            const texto = diaAtivo.toLocaleDateString('pt-BR', { weekday: 'short', day: 'numeric', month: 'short' });
            return texto.charAt(0).toUpperCase() + texto.slice(1);
        }
        const d0 = dias[0];
        const d6 = dias[6];
        const m0 = d0.toLocaleDateString('pt-BR', { month: 'short' });
        const m6 = d6.toLocaleDateString('pt-BR', { month: 'short', year: 'numeric' });
        return `${d0.getDate()} ${m0} – ${d6.getDate()} ${m6}`;
    };

    return (
        <FaixaContext.Provider value={faixa}>
        <AppLayout fullHeight={telaFixa}>
            <Head title="Agenda" />
            <div className={telaFixa ? 'contents' : '-mx-4 -mt-4 sm:-mx-6 sm:-mt-6'}>
            <AgendaViewTabs active="calendar" />

            {/* ───────────── Celular ───────────── */}
            <div className={telaFixa ? 'hidden' : 'flex flex-col lg:hidden'}>
                <CabecalhoCelular
                    dia={diaAtivo}
                    onDia={navegarDiaCelular}
                    calendarioAberto={calendarioMobileAberto}
                    onCalendario={() => setCalendarioMobileAberto(aberto => !aberto)}
                    diasMarcados={diasMarcados}
                    entidades={entidades}
                    entidadeId={entidadeId}
                    onEntidade={setEntidadeId}
                    temVisaoGeral={temVisaoGeral}
                    onBloquear={abrirBloqueioNoDia}
                />

                {!temEntidades ? (
                    <AgendaVazia usaRecursos={usaRecursos} tela="celular" />
                ) : (
                    <DayTimeline
                        dia={diaAtivo}
                        agendamentos={agendamentos}
                        livres={livresDoDia}
                        mostrarQuem={entidadeId === ALL_PROFESSIONALS_ID}
                        onDetalhe={abrirDetalhe}
                        onNovo={(hora, entidade) => abrirNovoNoHorario(toISO(diaAtivo), hora, entidade)}
                        loading={loading}
                    />
                )}
            </div>

            {/* ───────────── Computador ───────────── */}
            <div className={telaFixa ? 'flex flex-1 overflow-hidden' : 'hidden'}>
                <PainelLateral
                    dia={diaAtivo}
                    onDia={irPara}
                    diasMarcados={diasMarcados}
                    entidades={entidades}
                    entidadeId={entidadeId}
                    onEntidade={setEntidadeId}
                    temVisaoGeral={temVisaoGeral}
                    tipoEntidade={tipoEntidade}
                />

                <div className="flex min-h-0 flex-1 flex-col overflow-hidden">
                    <BarraFerramentas
                        visao={visaoDesktop}
                        onVisao={escolherVisao}
                        onAnterior={anteriorDesktop}
                        onProximo={proximoDesktop}
                        onHoje={() => irPara(new Date())}
                        periodo={periodo()}
                        carregando={loading}
                        temEntidades={temEntidades}
                        usaRecursos={usaRecursos}
                        onBloquear={abrirBloqueioNoDia}
                        onNovo={abrirNovoNoDia}
                    />

                    {!temEntidades ? (
                        <AgendaVazia usaRecursos={usaRecursos} tela="computador" />
                    ) : visaoDesktop === 'dia' ? (
                        <DayByProfessionalGrid
                            dia={diaAtivo}
                            colunas={entidadeId === ALL_PROFESSIONALS_ID ? entidades : entidades.filter(e => e.id === entidadeId)}
                            agendamentos={agendamentos}
                            filtrarPorProfissional={tipoEntidade === 'profissional'}
                            onSlotClick={abrirNovoNoHorario}
                            onDetalhe={abrirDetalhe}
                        />
                    ) : (
                        <WeekGrid
                            dias={dias}
                            agendamentos={agendamentos}
                            loading={false}
                            onSlotClick={(data, hora) => nova.abrir({ data, hora })}
                            onDetalhe={abrirDetalhe}
                        />
                    )}
                </div>
            </div>

            {/* ───────────── Janelas ───────────── */}
            {detalhe && (
                <DetalheModal
                    detalhe={detalhe}
                    onClose={() => setDetalhe(null)}
                    onConcluir={concluir}
                    onMarcarFalta={marcarFalta}
                    onCancelar={cancelar}
                    onSalvar={salvarEdicao}
                />
            )}
            <DetalheBloqueioModal bloqueio={bloqueio} />
            <NovoBloqueioModal bloqueio={bloqueio} entidades={entidades} tipoEntidade={tipoEntidade} />
            <NovoAgendamentoModal
                nova={nova}
                usaRecursos={usaRecursos}
                tipoEntidade={tipoEntidade}
                combinada={agenda.modo === 'combinada'}
                nomeRecurso={agenda.recurso}
                profissionais={profissionais}
                recursos={recursos}
                servicos={servicos}
            />
            </div>
        </AppLayout>
        </FaixaContext.Provider>
    );
}
