import { Head, Link, router } from '@inertiajs/react';
import ServicosCombo, { resumoServicos } from '@/Components/ServicosCombo';
import { useState, useEffect, useCallback, useMemo, useRef } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import AgendaViewTabs from '@/Components/AgendaViewTabs';
import RepeticaoCampos, { Repeticao } from '@/Components/Agenda/RepeticaoCampos';
import Modal from '@/Components/Modal';
import { PageProps, Recurso, Tenant } from '@/types';
import { corDaEquipe } from '@/lib/coresEquipe';
import { AgendamentoCalendario, ClienteBusca, EntidadeAgenda, Expediente, ServicoAgenda } from '@/Components/Agenda/tipos';
import { ALL_PROFESSIONALS_ID, FAIXA_PADRAO, Faixa, FaixaContext, addDays, addMinutesToTime, descricaoServico, fmtDiaLongo, fmtHora, getDateSP, getMinutosSP, horariosLivres, isValidPhone, minutoFim, normalizePhone, professionalColor, startOfWeek, toISO } from '@/Components/Agenda/utils';
import { MiniCalendar } from '@/Components/Agenda/MiniCalendar';
import { DayByProfessionalGrid, WeekGrid } from '@/Components/Agenda/Grades';
import { DayTimeline } from '@/Components/Agenda/DayTimeline';
import { DetalheModal } from '@/Components/Agenda/DetalheModal';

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

// ─── Main ─────────────────────────────────────────────────────────────────────

export default function Agenda({ tenant, agenda, recursos, profissionais, servicos, faixa_horaria, expediente = [] }: Props) {
    const usaRecursos = agenda.modo === 'recurso';
    const entidades = useMemo<EntidadeAgenda[]>(() =>
        usaRecursos
            ? recursos.map(r => ({ id: r.id, nome: r.nome, tipo: 'recurso' as const, cor: corDaEquipe(r.id).accent }))
            : profissionais.map(p => ({ id: p.id, nome: p.nome, tipo: 'profissional' as const, cor: professionalColor(p.id).accent })),
    [profissionais, recursos, usaRecursos]);

    const temVisaoGeral = !usaRecursos && profissionais.length > 1;
    // Desktop: "dia" mostra uma coluna por profissional (padrão com equipe);
    // "semana" mantém a grade semanal. A escolha fica salva no navegador.
    const [visaoDesktop, setVisaoDesktop] = useState<'dia' | 'semana'>(() => {
        const salva = typeof window !== 'undefined' ? window.localStorage.getItem('agendou:agenda-visao') : null;
        if (salva === 'dia' || salva === 'semana') return salva;
        return temVisaoGeral ? 'dia' : 'semana';
    });
    const escolherVisao = (visao: 'dia' | 'semana') => {
        setVisaoDesktop(visao);
        window.localStorage.setItem('agendou:agenda-visao', visao);
    };

    const [semana, setSemana]         = useState(() => startOfWeek(new Date()));
    const [diaAtivo, setDiaAtivo]     = useState(() => new Date());
    const [calendarioMobileAberto, setCalendarioMobileAberto] = useState(false);
    // No celular a agenda rola a página inteira, como as outras telas. A tela
    // fixa com rolagem interna fica só para a grade da semana no computador.
    const [telaFixa, setTelaFixa] = useState(() => typeof window !== 'undefined' && window.matchMedia('(min-width: 1024px)').matches);
    useEffect(() => {
        const mq = window.matchMedia('(min-width: 1024px)');
        const atualizar = () => setTelaFixa(mq.matches);
        mq.addEventListener('change', atualizar);
        return () => mq.removeEventListener('change', atualizar);
    }, []);
    const [entidadeId, setEntidadeId] = useState<number>(() => temVisaoGeral ? ALL_PROFESSIONALS_ID : (entidades[0]?.id ?? 0));
    const [agendamentos, setAgs]      = useState<AgendamentoCalendario[]>([]);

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
    const [loading, setLoading]       = useState(false);
    const [detalhe, setDetalhe]       = useState<AgendamentoCalendario | null>(null);
    const [detalheBloqueio, setDetalheBloqueio] = useState<AgendamentoCalendario | null>(null);
    const [modalNova, setModalNova]   = useState<{ data: string; hora: string; profissionalId?: number } | null>(null);
    const [modalBloqueio, setModalBloqueio] = useState<{ data: string; hora: string } | null>(null);
    const [bloqueioForm, setBloqueioForm] = useState({ fim: '10:00', motivo: '' });
    const [bloqueioEntidadeId, setBloqueioEntidadeId] = useState<number>(() => entidades[0]?.id ?? 0);
    const [erroBloqueio, setErroBloqueio] = useState<string | null>(null);
    const [novaForm, setNovaForm]     = useState({ nome: '', tel: '', fim: '', obs: '', servicoId: 0, extras: [] as number[], repetir: '' as Repeticao, repeticoes: '' });
    const [clientesEncontrados, setClientesEncontrados] = useState<ClienteBusca[]>([]);
    const [buscandoCliente, setBuscandoCliente] = useState(false);
    const [clienteSelecionadoId, setClienteSelecionadoId] = useState<number | null>(null);
    const clienteBuscaTimer = useRef<number | null>(null);
    const [novoProfissionalId, setNovoProfissionalId] = useState<number>(() => profissionais[0]?.id ?? 0);
    const [novoRecursoId, setNovoRecursoId] = useState<number>(() => recursos[0]?.id ?? 0);
    const [salvando, setSalvando]     = useState(false);
    const [erroReserva, setErroReserva] = useState<string | null>(null);
    const telefoneValido = isValidPhone(novaForm.tel);

    const pesquisarCliente = (valor: string) => {
        setClienteSelecionadoId(null);
        if (clienteBuscaTimer.current) window.clearTimeout(clienteBuscaTimer.current);

        const termo = valor.trim();
        if (termo.length < 2) {
            setClientesEncontrados([]);
            setBuscandoCliente(false);
            return;
        }

        setBuscandoCliente(true);
        clienteBuscaTimer.current = window.setTimeout(async () => {
            try {
                const response = await fetch(`${route('tenant.clientes.search')}?q=${encodeURIComponent(termo)}`, {
                    headers: { Accept: 'application/json' },
                });
                const payload = await response.json() as { clientes?: ClienteBusca[] };
                setClientesEncontrados(response.ok ? (payload.clientes ?? []) : []);
            } catch {
                setClientesEncontrados([]);
            } finally {
                setBuscandoCliente(false);
            }
        }, 300);
    };

    const selecionarCliente = (cliente: ClienteBusca) => {
        setClienteSelecionadoId(cliente.id);
        setNovaForm(form => ({ ...form, nome: cliente.nome, tel: normalizePhone(cliente.telefone) }));
        setClientesEncontrados([]);
    };

    const abrirBloqueio = (data: string, hora: string) => {
        setBloqueioEntidadeId(entidadeId || entidades[0]?.id || 0);
        setBloqueioForm({ fim: addMinutesToTime(hora, 60), motivo: '' });
        setErroBloqueio(null);
        setModalBloqueio({ data, hora });
    };

    const abrirDetalhe = (evento: AgendamentoCalendario) => {
        // O almoço é configurado em Profissionais → Horários; aqui só aparece.
        if (evento.tipo === 'intervalo') return;
        if (evento.tipo === 'bloqueio') setDetalheBloqueio(evento);
        else setDetalhe(evento);
    };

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

    const servicosDisponiveis = useMemo(() => servicos.filter(servico =>
        (tipoEntidade === 'recurso' || servico.profissional_ids.length === 0 || servico.profissional_ids.includes(novoProfissionalId))
        && (tipoEntidade === 'profissional' || servico.recurso_ids.length === 0 || servico.recurso_ids.includes(novoRecursoId))
    ), [novoProfissionalId, novoRecursoId, servicos, tipoEntidade]);

    // Término = soma dos serviços com a duração própria do profissional.
    const fimPara = (servicoIds: number[], profissionalId: number, padrao: string) => {
        const ids = servicoIds.filter(Boolean);
        if (!modalNova || ids.length === 0) return padrao;
        return addMinutesToTime(modalNova.hora, resumoServicos(ids, servicos, profissionalId).duracao);
    };

    const atualizarServico = (servicoId: number) => {
        setNovaForm(form => {
            const extras = form.extras.filter(id => id !== servicoId);
            return { ...form, servicoId, extras, fim: fimPara([servicoId, ...extras], novoProfissionalId, form.fim) };
        });
    };

    const atualizarExtras = (extras: number[]) => {
        setNovaForm(form => ({ ...form, extras, fim: fimPara([form.servicoId, ...extras], novoProfissionalId, form.fim) }));
    };

    const atualizarProfissional = (profissionalId: number) => {
        setNovoProfissionalId(profissionalId);
        const opcoes = servicos.filter(servico =>
            servico.profissional_ids.length === 0 || servico.profissional_ids.includes(profissionalId)
        );
        const servico = opcoes[0];
        setNovaForm(form => ({
            ...form,
            servicoId: servico?.id ?? 0,
            extras: [],
            fim: modalNova
                ? (servico ? fimPara([servico.id], profissionalId, form.fim) : addMinutesToTime(modalNova.hora, 30))
                : form.fim,
        }));
    };

    const dias = useMemo(() => Array.from({ length: 7 }, (_, i) => addDays(semana, i)), [semana]);

    const dotDates = useMemo(() => {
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

    useEffect(() => {
        if (!modalNova) return;

        setNovaForm(form => {
            const servicoInicial = servicosDisponiveis.find(servico => servico.id === form.servicoId)
                ?? servicosDisponiveis[0];
            const profissionalInicial = tipoEntidade === 'profissional' ? (modalNova.profissionalId || entidadeId || profissionais[0]?.id || 0) : 0;
            return {
                ...form,
                servicoId: servicoInicial?.id ?? 0,
                extras: [],
                fim: servicoInicial
                    ? addMinutesToTime(modalNova.hora, resumoServicos([servicoInicial.id], servicos, profissionalInicial).duracao)
                    : addMinutesToTime(modalNova.hora, 30),
            };
        });
        if (tipoEntidade === 'profissional') {
            setNovoProfissionalId(modalNova.profissionalId || entidadeId || profissionais[0]?.id || 0);
        }
        setErroReserva(null);
    }, [entidadeId, modalNova, profissionais, servicos, servicosDisponiveis, tipoEntidade]);

    const navegarDia = (d: Date) => {
        setDiaAtivo(d);
        setSemana(startOfWeek(d));
        setCalendarioMobileAberto(false);
    };

    const horaInicialReserva = () => {
        if (toISO(diaAtivo) !== getDateSP(new Date().toISOString())) return '09:00';

        const agora = getMinutosSP(new Date().toISOString());
        const proximoIntervalo = Math.ceil(agora / 30) * 30;
        const minutos = Math.min(Math.max(proximoIntervalo, faixa.inicio * 60), (faixa.fim - 1) * 60);

        return `${String(Math.floor(minutos / 60)).padStart(2, '0')}:${String(minutos % 60).padStart(2, '0')}`;
    };

    // O "+" da barra de baixo, na agenda, abre o agendamento no dia que está na tela.
    useEffect(() => {
        const abrir = () => {
            if (entidades.length > 0) setModalNova({ data: toISO(diaAtivo), hora: horaInicialReserva() });
        };
        window.addEventListener('agenda:novo', abrir);
        return () => window.removeEventListener('agenda:novo', abrir);
    });

    const prevWeek = () => { const s = addDays(semana, -7); setSemana(s); setDiaAtivo(s); };
    const nextWeek = () => { const s = addDays(semana,  7); setSemana(s); setDiaAtivo(s); };
    const irDia = (delta: number) => { const d = addDays(diaAtivo, delta); setDiaAtivo(d); setSemana(startOfWeek(d)); };
    const anteriorDesktop = () => (visaoDesktop === 'dia' ? irDia(-1) : prevWeek());
    const proximoDesktop = () => (visaoDesktop === 'dia' ? irDia(1) : nextWeek());
    const goToday  = () => { const t = new Date(); setSemana(startOfWeek(t)); setDiaAtivo(t); };

    const cancelar = (id: number, escopo: 'este' | 'serie' = 'este') => {
        router.patch(route('tenant.agendamentos.cancelar', id), { escopo }, {
            onSuccess: () => { setDetalhe(null); carregar(); },
        });
    };
    const concluir = (id: number) => {
        router.patch(route('tenant.agendamentos.concluir', id), {}, {
            onSuccess: () => { setDetalhe(null); carregar(); },
        });
    };
    const marcarFalta = (id: number) => {
        router.patch(route('tenant.agendamentos.no-show', id), {}, {
            onSuccess: () => { setDetalhe(null); carregar(); },
        });
    };
    const salvarEdicao = (id: number, dados: { cliente_nome: string; cliente_telefone: string; inicio: string; fim: string; status: string }) => {
        router.put(route('tenant.agendamentos.update', id), dados, {
            onSuccess: () => { setDetalhe(null); carregar(); },
        });
    };

    const criarReserva = () => {
        const servico = servicos.find(item => item.id === novaForm.servicoId);
        const requerProfissional = servico?.requer_profissional ?? tipoEntidade === 'profissional';
        const requerRecurso = servico?.requer_recurso ?? tipoEntidade === 'recurso';
        if (!modalNova || (requerProfissional && !novoProfissionalId) || (requerRecurso && !(tipoEntidade === 'recurso' ? entidadeId : novoRecursoId))) return;
        if (!telefoneValido) {
            setErroReserva('Informe um telefone válido com DDD, por exemplo: 54999999999.');
            return;
        }
        setSalvando(true);
        setErroReserva(null);
        const base = {
            cliente_nome:      novaForm.nome,
            cliente_telefone:  normalizePhone(novaForm.tel),
            inicio:            `${modalNova.data}T${modalNova.hora}:00`,
            fim:               novaForm.fim
                ? `${modalNova.data}T${novaForm.fim}:00`
                : `${modalNova.data}T${addMinutesToTime(modalNova.hora, 30)}:00`,
            observacoes:       novaForm.obs,
            servico_id:        novaForm.servicoId || undefined,
            servico_ids:       novaForm.servicoId ? [novaForm.servicoId, ...novaForm.extras] : [],
            notificar_cliente: false as boolean,
            ...(novaForm.repetir ? { repetir: novaForm.repetir, repeticoes: novaForm.repeticoes ? Number(novaForm.repeticoes) : null } : {}),
        };
        const payload = {
            ...base,
            ...(requerProfissional ? { profissional_id: novoProfissionalId } : {}),
            ...(requerRecurso ? { recurso_id: tipoEntidade === 'recurso' ? entidadeId : novoRecursoId } : {}),
        };

        router.post(route('tenant.agendamentos.store'), payload, {
            onSuccess: () => {
                setModalNova(null);
                setNovaForm({ nome: '', tel: '', fim: '', obs: '', servicoId: 0, extras: [], repetir: '', repeticoes: '' });
                setClientesEncontrados([]);
                setClienteSelecionadoId(null);
                carregar();
            },
            onError: errors => {
                const msg = Object.values(errors)[0] as string;
                setErroReserva(msg ?? 'Erro ao criar agendamento.');
            },
            onFinish: () => setSalvando(false),
        });
    };

    const criarBloqueio = () => {
        if (!modalBloqueio || !bloqueioEntidadeId) return;
        if (bloqueioForm.fim <= modalBloqueio.hora) {
            setErroBloqueio('O término deve ser posterior ao início.');
            return;
        }

        setSalvando(true);
        setErroBloqueio(null);
        const entidade = entidades.find(item => item.id === bloqueioEntidadeId);
        const payload = {
            inicio: `${modalBloqueio.data}T${modalBloqueio.hora}:00`,
            fim: `${modalBloqueio.data}T${bloqueioForm.fim}:00`,
            motivo: bloqueioForm.motivo,
            ...(entidade?.tipo === 'recurso'
                ? { recurso_id: bloqueioEntidadeId }
                : { profissional_id: bloqueioEntidadeId }),
        };

        router.post(route('tenant.agenda.bloqueios.store'), payload, {
            onSuccess: () => {
                setModalBloqueio(null);
                carregar();
            },
            onError: errors => setErroBloqueio((Object.values(errors)[0] as string) ?? 'Erro ao bloquear horário.'),
            onFinish: () => setSalvando(false),
        });
    };

    const removerBloqueio = (id: number) => {
        if (!window.confirm('Remover este bloqueio e liberar o horário?')) return;
        router.delete(route('tenant.agenda.bloqueios.destroy', id), {
            onSuccess: () => {
                setDetalheBloqueio(null);
                carregar();
            },
        });
    };

    const fmtRange = () => {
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

            {/* ───────────── Mobile ───────────── */}
            <div className={telaFixa ? 'hidden' : 'flex flex-col lg:hidden'}>
                {/* Topo fixo ao rolar: navegação do dia, calendário e profissionais */}
                <div className="glass-bar sticky top-14 z-[5] shrink-0" style={{ borderBottom: '1px solid var(--border)' }}>
                    {/* Day navigation row */}
                    <div className="flex items-center gap-2 px-4 py-3">
                        <button
                            onClick={() => navegarDia(addDays(diaAtivo, -1))}
                            aria-label="Dia anterior"
                            className="flex h-10 w-10 items-center justify-center rounded-lg transition-colors hover:bg-(--bg-surface-2)"
                            style={{ color: 'var(--text-3)' }}
                        >
                            <svg width={13} height={13} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round">
                                <path d="M15 18l-6-6 6-6" />
                            </svg>
                        </button>
                        <button
                            type="button"
                            onClick={() => setCalendarioMobileAberto(aberto => !aberto)}
                            aria-expanded={calendarioMobileAberto}
                            className="flex min-h-10 min-w-0 flex-1 items-center justify-center gap-2 rounded-lg px-2 text-center text-[13px] font-semibold text-primary hover:bg-(--bg-surface-2)"
                        >
                            <svg width={14} height={14} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden>
                                <rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 11h18"/>
                            </svg>
                            <span className="truncate">{fmtDiaLongo(diaAtivo)}</span>
                        </button>
                        <button
                            onClick={() => navegarDia(addDays(diaAtivo, 1))}
                            aria-label="Próximo dia"
                            className="flex h-10 w-10 items-center justify-center rounded-lg transition-colors hover:bg-(--bg-surface-2)"
                            style={{ color: 'var(--text-3)' }}
                        >
                            <svg width={13} height={13} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round">
                                <path d="M9 18l6-6-6-6" />
                            </svg>
                        </button>
                        {entidades.length > 0 && (
                            <button
                                type="button"
                                onClick={() => abrirBloqueio(toISO(diaAtivo), horaInicialReserva())}
                                aria-label="Bloquear horário"
                                title="Bloquear horário"
                                className="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg transition-colors hover:bg-(--bg-surface-2)"
                                style={{ color: 'var(--text-2)', border: '1px solid var(--border)' }}
                            >
                                <svg width={15} height={15} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden>
                                    <rect x="5" y="10" width="14" height="10" rx="2" /><path d="M8 10V7a4 4 0 0 1 8 0v3" />
                                </svg>
                            </button>
                        )}
                    </div>

                    {calendarioMobileAberto && (
                        <div style={{ borderTop: '1px solid var(--border)' }}>
                            <MiniCalendar selected={diaAtivo} onSelect={navegarDia} dotDates={dotDates} />
                        </div>
                    )}

                    {/* Entity pills */}
                    {entidades.length > 1 && (
                        <div className="flex gap-2 overflow-x-auto scroll-hidden px-4 pb-3">
                            {temVisaoGeral && (
                                <button
                                    onClick={() => setEntidadeId(ALL_PROFESSIONALS_ID)}
                                    className="flex min-h-10 shrink-0 items-center rounded-full px-3 py-1.5 text-xs font-medium transition-all"
                                    style={{
                                        background: entidadeId === ALL_PROFESSIONALS_ID ? 'var(--jade)' : 'var(--bg-surface-2)',
                                        color: entidadeId === ALL_PROFESSIONALS_ID ? 'var(--accent-contrast)' : 'var(--text-2)',
                                    }}
                                >
                                    Todos
                                </button>
                            )}
                            {entidades.map(e => (
                                <button
                                    key={e.id}
                                    onClick={() => setEntidadeId(e.id)}
                                    className="flex min-h-10 shrink-0 items-center rounded-full px-3 py-1.5 text-xs font-medium transition-all"
                                    style={{
                                        background: entidadeId === e.id ? 'var(--jade)' : 'var(--bg-surface-2)',
                                        color: entidadeId === e.id ? 'var(--accent-contrast)' : 'var(--text-2)',
                                    }}
                                >
                                    <span className="mr-1.5 h-2 w-2 rounded-full" style={{ background: e.cor }} />
                                    {e.nome}
                                </button>
                            ))}
                        </div>
                    )}
                </div>

                {entidades.length === 0 ? (
                    <div className="flex min-h-[50vh] flex-col items-center justify-center gap-3 px-6 text-center">
                        <p className="font-medium text-primary">{usaRecursos ? 'Cadastre sua primeira quadra' : 'Prepare a agenda'}</p>
                        <p className="text-sm" style={{ color: 'var(--text-3)' }}>
                            {usaRecursos
                                ? 'Antes de reservar um horário, informe a quadra, o valor e os horários disponíveis.'
                                : 'Cadastre quem atende e defina os horários disponíveis.'}
                        </p>
                        <Link href={route(usaRecursos ? 'tenant.recursos.index' : 'tenant.profissionais.index')} className="btn-primary min-h-11">
                            {usaRecursos ? 'Cadastrar quadra' : 'Configurar agenda'}
                        </Link>
                    </div>
                ) : (
                    <DayTimeline
                        dia={diaAtivo}
                        agendamentos={agendamentos}
                        livres={livresDoDia}
                        mostrarQuem={entidadeId === ALL_PROFESSIONALS_ID}
                        onDetalhe={abrirDetalhe}
                        onNovo={(hora, entidade) => setModalNova({
                            data: toISO(diaAtivo),
                            hora,
                            profissionalId: tipoEntidade === 'profissional' ? entidade : undefined,
                        })}
                        loading={loading}
                    />
                )}
            </div>

            {/* ───────────── Desktop ───────────── */}
            <div className={telaFixa ? 'flex flex-1 overflow-hidden' : 'hidden'}>
                {/* Left panel */}
                <aside
                    className="flex flex-col overflow-y-auto overscroll-contain scroll-hidden shrink-0"
                    style={{ width: 220, borderRight: '1px solid var(--border)', background: 'var(--glass-bg)' }}
                >
                    <MiniCalendar
                        selected={diaAtivo}
                        onSelect={d => { setDiaAtivo(d); setSemana(startOfWeek(d)); }}
                        dotDates={dotDates}
                    />

                    {/* Entity selector */}
                    {entidades.length > 0 && (
                        <div style={{ borderTop: '1px solid var(--border)', padding: '12px 8px 8px' }}>
                            <p className="label px-2 mb-2">
                                {entidades[0].tipo === 'profissional' ? 'Profissionais' : 'Recursos'}
                            </p>
                            {temVisaoGeral && (
                                <button
                                    onClick={() => setEntidadeId(ALL_PROFESSIONALS_ID)}
                                    className="mb-0.5 flex w-full items-center gap-2 rounded-lg px-2 py-2 text-left transition-all"
                                    style={{
                                        background: entidadeId === ALL_PROFESSIONALS_ID ? 'var(--jade-light)' : 'transparent',
                                        color: entidadeId === ALL_PROFESSIONALS_ID ? 'var(--jade)' : 'var(--text-2)',
                                        fontSize: 13,
                                        fontWeight: entidadeId === ALL_PROFESSIONALS_ID ? 500 : 400,
                                    }}
                                >
                                    <span className="flex h-3 w-3 items-center justify-center">
                                        <span className="h-2 w-2 rounded-full bg-(--jade)" />
                                    </span>
                                    Visão geral
                                </button>
                            )}
                            {entidades.map(e => (
                                <button
                                    key={e.id}
                                    onClick={() => setEntidadeId(e.id)}
                                    className="mb-0.5 flex w-full items-center gap-2 rounded-lg px-2 py-2 text-left transition-all"
                                    style={{
                                        background: entidadeId === e.id ? 'var(--jade-light)' : 'transparent',
                                        color: entidadeId === e.id ? 'var(--jade)' : 'var(--text-2)',
                                        fontSize: 13,
                                        fontWeight: entidadeId === e.id ? 500 : 400,
                                    }}
                                >
                                    <span
                                        className="h-2 w-2 shrink-0 rounded-full"
                                        style={{ background: e.cor }}
                                    />
                                    {e.nome}
                                </button>
                            ))}
                        </div>
                    )}

                    {/* Legend */}
                    <div style={{ borderTop: '1px solid var(--border)', padding: '12px 10px 8px', marginTop: 'auto' }}>
                        <p className="label px-2 mb-2">Legenda</p>
                        {(tipoEntidade === 'profissional'
                            ? entidades.map(e => ({ accent: e.cor, label: e.nome }))
                            : [
                                { accent: 'var(--tone-green)', label: 'WhatsApp' },
                                { accent: 'var(--tone-blue)', label: 'Manual' },
                                { accent: '#6b7280', label: 'Concluído' },
                                { accent: 'var(--danger-text)', label: 'Cancelado' },
                            ]
                        ).map(l => (
                            <div key={l.label} className="flex items-center gap-2 px-2 py-0.5">
                                <span className="h-2.5 w-2.5 shrink-0 rounded-xs" style={{ background: l.accent, opacity: 0.85 }} />
                                <span style={{ fontSize: 11, color: 'var(--text-3)' }}>{l.label}</span>
                            </div>
                        ))}
                        <div className="mt-1 flex items-center gap-2 px-2 py-0.5">
                            <span className="h-2.5 w-2.5 shrink-0 rounded-xs" style={{ background: 'var(--tone-slate)', opacity: 0.85 }} />
                            <span style={{ fontSize: 11, color: 'var(--text-3)' }}>Bloqueado</span>
                        </div>
                    </div>
                </aside>

                {/* Main area */}
                <div className="flex min-h-0 flex-1 flex-col overflow-hidden">
                    {/* Toolbar */}
                    <div
                        className="flex shrink-0 items-center gap-3 px-5 py-3"
                        style={{ borderBottom: '1px solid var(--border)' }}
                    >
                        <button
                            type="button"
                            onClick={anteriorDesktop}
                            aria-label={visaoDesktop === 'dia' ? 'Dia anterior' : 'Semana anterior'}
                            className="flex h-10 w-10 items-center justify-center rounded-lg transition-colors hover:bg-(--bg-surface-2)"
                            style={{ color: 'var(--text-3)' }}
                        >
                            <svg width={13} height={13} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round">
                                <path d="M15 18l-6-6 6-6" />
                            </svg>
                        </button>

                        <button
                            onClick={goToday}
                            className="rounded-lg px-3 py-1.5 text-xs font-medium transition-colors hover:bg-(--bg-surface-2)"
                            style={{ border: '1px solid var(--border-strong)', color: 'var(--text-2)' }}
                        >
                            Hoje
                        </button>

                        <button
                            type="button"
                            onClick={proximoDesktop}
                            aria-label={visaoDesktop === 'dia' ? 'Próximo dia' : 'Próxima semana'}
                            className="flex h-10 w-10 items-center justify-center rounded-lg transition-colors hover:bg-(--bg-surface-2)"
                            style={{ color: 'var(--text-3)' }}
                        >
                            <svg width={13} height={13} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round">
                                <path d="M9 18l6-6-6-6" />
                            </svg>
                        </button>

                        <span className="whitespace-nowrap text-sm font-medium" style={{ color: 'var(--text-2)' }}>
                            {fmtRange()}
                        </span>

                        <div className="ml-2 flex rounded-lg p-0.5" style={{ border: '1px solid var(--border-strong)' }} role="group" aria-label="Visualização">
                            {(['dia', 'semana'] as const).map(visao => (
                                <button
                                    key={visao}
                                    type="button"
                                    onClick={() => escolherVisao(visao)}
                                    aria-pressed={visaoDesktop === visao}
                                    className="rounded-md px-3 py-1 text-xs font-medium transition-colors"
                                    style={visaoDesktop === visao
                                        ? { background: 'var(--bg-surface-2)', color: 'var(--text-1)' }
                                        : { color: 'var(--text-3)' }}
                                >
                                    {visao === 'dia' ? 'Dia' : 'Semana'}
                                </button>
                            ))}
                        </div>

                        <div className="flex-1" />

                        {loading && (
                            <svg className="h-4 w-4 animate-spin" fill="none" viewBox="0 0 24 24" style={{ color: 'var(--text-3)' }}>
                                <circle className="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" strokeWidth="4" />
                                <path className="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" />
                            </svg>
                        )}

                        {entidades.length > 0 && (
                            <>
                                <Link
                                    href={route(usaRecursos ? 'tenant.recursos.index' : 'tenant.profissionais.index')}
                                    className="btn-secondary whitespace-nowrap text-sm"
                                >
                                    Configurar horários
                                </Link>
                                <button
                                    onClick={() => abrirBloqueio(toISO(diaAtivo), horaInicialReserva())}
                                    className="btn-secondary whitespace-nowrap text-sm"
                                >
                                    <svg width={12} height={12} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
                                        <rect x="5" y="10" width="14" height="10" rx="2" /><path d="M8 10V7a4 4 0 0 1 8 0v3" />
                                    </svg>
                                    Bloquear
                                </button>

                                <button
                                    onClick={() => setModalNova({ data: toISO(diaAtivo), hora: horaInicialReserva() })}
                                    className="btn-primary whitespace-nowrap text-sm"
                                >
                                    <svg width={12} height={12} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round">
                                        <path d="M12 5v14M5 12h14" />
                                    </svg>
                                    {usaRecursos ? 'Nova reserva' : 'Novo agendamento'}
                                </button>
                            </>
                        )}
                    </div>

                    {/* Week grid or empty state */}
                    {entidades.length === 0 ? (
                        <div className="flex flex-1 flex-col items-center justify-center gap-2">
                            <p className="font-medium text-primary">
                                {usaRecursos ? 'Nenhuma quadra cadastrada' : 'Nenhum profissional cadastrado'}
                            </p>
                            <p className="text-sm" style={{ color: 'var(--text-3)' }}>
                                {usaRecursos
                                    ? 'Cadastre a primeira quadra e os horários disponíveis para começar.'
                                    : 'Cadastre quem atende e os horários disponíveis.'}
                            </p>
                            <Link href={route(usaRecursos ? 'tenant.recursos.index' : 'tenant.profissionais.index')} className="btn-primary mt-2 min-h-11">
                                {usaRecursos ? 'Cadastrar primeira quadra' : 'Criar primeiro profissional'}
                            </Link>
                        </div>
                    ) : visaoDesktop === 'dia' ? (
                        <DayByProfessionalGrid
                            dia={diaAtivo}
                            colunas={entidadeId === ALL_PROFESSIONALS_ID ? entidades : entidades.filter(e => e.id === entidadeId)}
                            agendamentos={agendamentos}
                            filtrarPorProfissional={tipoEntidade === 'profissional'}
                            onSlotClick={(data, hora, colunaId) => setModalNova({
                                data,
                                hora,
                                profissionalId: tipoEntidade === 'profissional' ? colunaId : undefined,
                            })}
                            onDetalhe={abrirDetalhe}
                        />
                    ) : (
                        <WeekGrid
                            dias={dias}
                            agendamentos={agendamentos}
                            loading={false}
                            onSlotClick={(data, hora) => setModalNova({ data, hora })}
                            onDetalhe={abrirDetalhe}
                        />
                    )}
                </div>
            </div>

            {/* ── Detail modal ── */}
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

            {detalheBloqueio && (
                <Modal show maxWidth="sm" onClose={() => setDetalheBloqueio(null)}>
                    <div className="p-6">
                        <div className="mb-4 flex items-start justify-between">
                            <div>
                                <p className="label mb-1">Horário bloqueado</p>
                                <h3 className="text-xl font-semibold text-primary font-titulo">
                                    {detalheBloqueio.title}
                                </h3>
                            </div>
                            <button type="button" onClick={() => setDetalheBloqueio(null)} aria-label="Fechar detalhes do bloqueio" className="flex h-10 w-10 items-center justify-center rounded-full hover:bg-(--bg-surface-2)" style={{ color: 'var(--text-3)' }}>
                                <svg width={14} height={14} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5"><path d="M18 6L6 18M6 6l12 12" /></svg>
                            </button>
                        </div>
                        <div className="rounded-xl px-4 py-3 text-sm" style={{ background: 'var(--bg-surface-2)', color: 'var(--text-2)' }}>
                            <p>{new Date(detalheBloqueio.start).toLocaleDateString('pt-BR', { weekday: 'long', day: '2-digit', month: 'long', timeZone: 'America/Sao_Paulo' })}</p>
                            <p className="mt-1 font-medium">{fmtHora(detalheBloqueio.start)} – {fmtHora(detalheBloqueio.end)}</p>
                            {detalheBloqueio.profissional_nome && <p className="mt-1 text-xs" style={{ color: 'var(--text-3)' }}>{detalheBloqueio.profissional_nome}</p>}
                        </div>
                        <div className="mt-5 flex gap-2">
                            <button onClick={() => setDetalheBloqueio(null)} className="btn-secondary flex-1 justify-center">Fechar</button>
                            <button onClick={() => removerBloqueio(detalheBloqueio.id)} className="flex-1 justify-center rounded-lg px-4 py-2 text-sm font-medium" style={{ background: 'rgba(239,68,68,0.12)', color: 'var(--danger-text)' }}>
                                Remover bloqueio
                            </button>
                        </div>
                    </div>
                </Modal>
            )}

            {modalBloqueio && (
                <Modal show maxWidth="sm" onClose={() => setModalBloqueio(null)}>
                    <div>
                        <div className="p-6">
                            <div className="mb-4 flex items-start justify-between">
                                <div>
                                    <p className="label mb-1">Indisponibilidade</p>
                                    <h3 className="text-xl font-semibold text-primary font-titulo">Bloquear horário</h3>
                                </div>
                                <button type="button" onClick={() => setModalBloqueio(null)} aria-label="Fechar bloqueio de horário" className="flex h-10 w-10 items-center justify-center rounded-full hover:bg-(--bg-surface-2)" style={{ color: 'var(--text-3)' }}>
                                    <svg width={14} height={14} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5"><path d="M18 6L6 18M6 6l12 12" /></svg>
                                </button>
                            </div>
                            <div className="space-y-3">
                                <p className="rounded-xl px-3 py-2 text-sm" style={{ background: 'var(--bg-surface-2)', color: 'var(--text-2)' }}>
                                    {new Date(modalBloqueio.data + 'T12:00:00').toLocaleDateString('pt-BR', { weekday: 'long', day: '2-digit', month: 'long' })}
                                </p>
                                <div>
                                    <label className="label mb-1" htmlFor="bloqueio-entidade">{tipoEntidade === 'recurso' ? 'Recurso' : 'Profissional'}</label>
                                    <select id="bloqueio-entidade" value={bloqueioEntidadeId} onChange={e => setBloqueioEntidadeId(Number(e.target.value))} className="input">
                                        {entidades.map(entidade => <option key={`${entidade.tipo}-${entidade.id}`} value={entidade.id}>{entidade.nome}</option>)}
                                    </select>
                                </div>
                                <div className="grid grid-cols-2 gap-3">
                                    <div>
                                        <label className="label mb-1" htmlFor="bloqueio-inicio">Início</label>
                                        <input
                                            id="bloqueio-inicio"
                                            type="time"
                                            value={modalBloqueio.hora}
                                            onChange={e => setModalBloqueio(current => current ? { ...current, hora: e.target.value } : current)}
                                            className="input"
                                        />
                                    </div>
                                    <div>
                                        <label className="label mb-1" htmlFor="bloqueio-fim">Término</label>
                                        <input id="bloqueio-fim" type="time" value={bloqueioForm.fim} onChange={e => setBloqueioForm(form => ({ ...form, fim: e.target.value }))} className="input" />
                                    </div>
                                </div>
                                <div>
                                    <label className="label mb-1" htmlFor="bloqueio-motivo">Motivo</label>
                                    <input id="bloqueio-motivo" value={bloqueioForm.motivo} onChange={e => setBloqueioForm(form => ({ ...form, motivo: e.target.value }))} maxLength={120} className="input" placeholder="Ex.: almoço, reunião ou folga" />
                                </div>
                            </div>
                            {erroBloqueio && <p className="mt-3 rounded-lg px-3 py-2 text-sm" style={{ background: 'rgba(239,68,68,0.1)', color: 'var(--danger-text)' }}>{erroBloqueio}</p>}
                            <div className="mt-5 flex gap-2">
                                <button onClick={() => setModalBloqueio(null)} className="btn-secondary flex-1 justify-center">Cancelar</button>
                                <button onClick={criarBloqueio} disabled={salvando || !bloqueioEntidadeId} className="btn-primary flex-1 justify-center">{salvando ? 'Salvando…' : 'Bloquear'}</button>
                            </div>
                        </div>
                    </div>
                </Modal>
            )}

            {/* ── New booking modal ── */}
            {modalNova && (
                <Modal show maxWidth="sm" onClose={() => { setModalNova(null); setErroReserva(null); }}>
                    <div>
                        <div className="p-6">
                            <div className="mb-1 flex items-start justify-between">
                                <h3
                                    className="text-xl font-semibold text-primary font-titulo"
                                >
                                    {usaRecursos ? 'Nova reserva' : 'Novo agendamento'}
                                </h3>
                                <button
                                    type="button"
                                    onClick={() => setModalNova(null)}
                                    aria-label="Fechar novo agendamento"
                                    className="flex h-7 w-7 items-center justify-center rounded-full transition-colors hover:bg-(--bg-surface-2)"
                                    style={{ color: 'var(--text-3)' }}
                                >
                                    <svg width={14} height={14} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round">
                                        <path d="M18 6L6 18M6 6l12 12" />
                                    </svg>
                                </button>
                            </div>
                            <p className="mb-4 text-sm" style={{ color: 'var(--text-3)' }}>
                                {new Date(modalNova.data + 'T12:00:00').toLocaleDateString('pt-BR', {
                                    weekday: 'long', day: '2-digit', month: 'long',
                                })} às {modalNova.hora}
                            </p>

                            <div className="space-y-3">
                                {tipoEntidade === 'profissional' && (
                                    <div>
                                        <label className="label mb-1" htmlFor="novo-agendamento-profissional">Profissional</label>
                                        <select
                                            id="novo-agendamento-profissional"
                                            value={novoProfissionalId}
                                            onChange={e => atualizarProfissional(Number(e.target.value))}
                                            className="input"
                                        >
                                            {profissionais.map(profissional => (
                                                <option key={profissional.id} value={profissional.id}>
                                                    {profissional.nome}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                )}
                                {servicosDisponiveis.length > 0 ? (
                                    <div>
                                        <label className="label mb-1" htmlFor="novo-agendamento-servico">Serviço</label>
                                        <select
                                            id="novo-agendamento-servico"
                                            value={novaForm.servicoId}
                                            onChange={e => atualizarServico(Number(e.target.value))}
                                            className="input"
                                        >
                                            {servicosDisponiveis.map(servico => (
                                                <option key={servico.id} value={servico.id}>
                                                    {servico.nome} — {descricaoServico(servico, novoProfissionalId)}
                                                </option>
                                            ))}
                                        </select>
                                        <ServicosCombo
                                            idPrefix="novo-agendamento"
                                            principalId={novaForm.servicoId || null}
                                            extras={novaForm.extras}
                                            onChange={atualizarExtras}
                                            opcoes={servicosDisponiveis}
                                            todos={servicos}
                                            profissionalId={novoProfissionalId}
                                        />
                                        <p className="mt-1 text-xs" style={{ color: 'var(--text-3)' }}>
                                            O término é calculado pela duração dos serviços.
                                        </p>
                                    </div>
                                ) : (
                                    <div className="rounded-xl px-3 py-2.5 text-xs" style={{ background: 'var(--bg-surface-2)', color: 'var(--text-3)', border: '1px solid var(--border)' }}>
                                        Nenhum serviço disponível para este profissional. A reserva será criada sem serviço, com 30 minutos.
                                    </div>
                                )}
                                {agenda.modo === 'combinada' && servicos.find(servico => servico.id === novaForm.servicoId)?.requer_recurso && (
                                    <div>
                                        <label className="label mb-1" htmlFor="novo-agendamento-recurso">{agenda.recurso}</label>
                                        <select
                                            id="novo-agendamento-recurso"
                                            value={novoRecursoId}
                                            onChange={e => setNovoRecursoId(Number(e.target.value))}
                                            className="input"
                                        >
                                            {recursos.map(recurso => <option key={recurso.id} value={recurso.id}>{recurso.nome}</option>)}
                                        </select>
                                    </div>
                                )}
                                <div className="relative">
                                    <label className="label mb-1" htmlFor="novo-agendamento-cliente">Cliente</label>
                                    <div className="relative">
                                        <input
                                            id="novo-agendamento-cliente"
                                            autoFocus
                                            value={novaForm.nome}
                                            onChange={event => {
                                                const nome = event.target.value;
                                                setNovaForm(form => ({ ...form, nome }));
                                                pesquisarCliente(nome);
                                            }}
                                            className="input pr-9"
                                            placeholder="Digite o nome para buscar"
                                            autoComplete="off"
                                        />
                                        {buscandoCliente && (
                                            <svg className="absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 animate-spin" viewBox="0 0 24 24" fill="none" style={{ color: 'var(--text-3)' }} aria-label="Buscando cliente">
                                                <circle cx="12" cy="12" r="9" stroke="currentColor" strokeWidth="3" opacity=".25" />
                                                <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" strokeWidth="3" strokeLinecap="round" />
                                            </svg>
                                        )}
                                    </div>
                                    {clientesEncontrados.length > 0 && (
                                        <div className="glass-pop absolute z-20 mt-1 max-h-52 w-full overflow-y-auto rounded-xl p-1 shadow-2xl" style={{ border: '1px solid var(--border-strong)' }}>
                                            {clientesEncontrados.map(cliente => (
                                                <button
                                                    key={cliente.id}
                                                    type="button"
                                                    onClick={() => selecionarCliente(cliente)}
                                                    className="flex w-full items-center justify-between gap-3 rounded-lg px-3 py-2.5 text-left transition-colors hover:bg-(--bg-surface-2)"
                                                >
                                                    <span className="min-w-0">
                                                        <span className="block truncate text-sm font-medium text-primary">{cliente.nome}</span>
                                                        <span className="block text-xs" style={{ color: 'var(--text-3)' }}>{cliente.telefone}</span>
                                                    </span>
                                                    <span className="shrink-0 text-[10px]" style={{ color: 'var(--text-3)' }}>
                                                        {cliente.agendamentos_count} ag.
                                                    </span>
                                                </button>
                                            ))}
                                        </div>
                                    )}
                                    {clienteSelecionadoId && (
                                        <p className="mt-1 text-xs" style={{ color: 'var(--jade)' }}>
                                            Cliente existente selecionado. Nome e telefone foram preenchidos automaticamente.
                                        </p>
                                    )}
                                </div>
                                <div>
                                    <label className="label mb-1" htmlFor="novo-agendamento-telefone">Telefone</label>
                                    <input
                                        id="novo-agendamento-telefone"
                                        value={novaForm.tel}
                                        onChange={event => {
                                            const tel = normalizePhone(event.target.value);
                                            setNovaForm(form => ({ ...form, tel }));
                                            pesquisarCliente(tel);
                                        }}
                                        className="input"
                                        inputMode="tel"
                                        autoComplete="tel"
                                        maxLength={13}
                                        aria-invalid={Boolean(novaForm.tel) && !telefoneValido}
                                        placeholder="54999999999"
                                    />
                                    {novaForm.tel && !telefoneValido && (
                                        <p className="mt-1 text-xs" style={{ color: 'var(--danger-text)' }}>
                                            Informe o telefone com DDD, por exemplo: 54999999999.
                                        </p>
                                    )}
                                </div>
                                <div>
                                    <label className="label mb-1" htmlFor="novo-agendamento-fim">Horário de término</label>
                                    <input
                                        id="novo-agendamento-fim"
                                        type="time"
                                        value={novaForm.fim}
                                        onChange={e => setNovaForm(f => ({ ...f, fim: e.target.value }))}
                                        className="input"
                                    />
                                </div>
                                <RepeticaoCampos
                                    repetir={novaForm.repetir}
                                    repeticoes={novaForm.repeticoes}
                                    onChange={(repetir, repeticoes) => setNovaForm(f => ({ ...f, repetir, repeticoes }))}
                                />
                                <div>
                                    <label className="label mb-1" htmlFor="novo-agendamento-observacoes">Observações</label>
                                    <textarea
                                        id="novo-agendamento-observacoes"
                                        value={novaForm.obs}
                                        onChange={e => setNovaForm(f => ({ ...f, obs: e.target.value }))}
                                        rows={2}
                                        className="input"
                                    />
                                </div>
                            </div>

                            {erroReserva && (
                                <p className="mt-3 rounded-lg px-3 py-2 text-sm" style={{ background: 'rgba(239,68,68,0.1)', color: 'var(--danger-text)' }}>
                                    {erroReserva}
                                </p>
                            )}

                            <div className="mt-4 flex gap-2">
                                <button
                                    onClick={() => { setModalNova(null); setErroReserva(null); }}
                                    className="btn-secondary flex-1 justify-center"
                                >
                                    Cancelar
                                </button>
                                <button
                                    onClick={criarReserva}
                                    disabled={salvando || !novaForm.nome || !telefoneValido || (tipoEntidade === 'profissional' && !novoProfissionalId) || (servicosDisponiveis.length > 0 && !novaForm.servicoId)}
                                    className="btn-primary flex-1 justify-center"
                                >
                                    {salvando ? 'Salvando…' : 'Confirmar'}
                                </button>
                            </div>
                        </div>
                    </div>
                </Modal>
            )}
            </div>
        </AppLayout>
        </FaixaContext.Provider>
    );
}
