import { Head, Link, router } from '@inertiajs/react';
import { useState, useEffect } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import AgendaViewTabs from '@/Components/AgendaViewTabs';
import { Agendamento } from '@/types';
import { useConfirm } from '@/hooks/useConfirm';
import { formatarTelefone } from '@/lib/telefone';
import { badgeOrigem, rotuloOrigem } from '@/lib/origem';
import { AgendamentosPageProps } from '@/Components/Agendamentos/tipos';
import { corRecurso, duracaoMin, fmtDt, fmtHora, nomeRecurso, partesData, statusBadge, statusLabel } from '@/Components/Agendamentos/utils';
import { AcoesAgendamento } from '@/Components/Agendamentos/AcoesAgendamento';
import { EditarReservaModal } from '@/Components/Agendamentos/EditarReservaModal';
import { NovaReservaModal } from '@/Components/Agendamentos/NovaReservaModal';

// ─── Main component ───────────────────────────────────────────────────────────

export default function AgendamentosIndex({
    tenant,
    agendamentos,
    recursos,
    profissionais,
    servicos,
    agenda,
    clienteInicial,
    sinalDisponivel,
    filtros,
}: AgendamentosPageProps) {
    const [modalAberto, setModalAberto] = useState(false);
    // No celular os filtros ficam recolhidos (só a busca aparece) para a lista
    // começar na primeira tela; abrem sozinhos se já houver filtro aplicado.
    const [filtrosAbertos, setFiltrosAbertos] = useState(() => Boolean(filtros.data || filtros.recurso_id || filtros.status));
    const podeCriarReserva = recursos.length > 0 || profissionais.length > 0;
    const rotaConfiguracaoAgenda = route(agenda.modo === "recurso" ? "tenant.recursos.index" : "tenant.profissionais.index");

    useEffect(() => {
        if (podeCriarReserva && new URLSearchParams(window.location.search).get("novo") === "1") {
            setModalAberto(true);
        }
    }, [podeCriarReserva]);

    const [agendamentoEditando, setAgendamentoEditando] =
        useState<Agendamento | null>(null);
    const { confirm, modal: confirmModal } = useConfirm();

    const filtrar = (e: React.FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        const fd = new FormData(e.currentTarget);
        const params: Record<string, string> = {};
        fd.forEach((v, k) => {
            if (v) params[k] = String(v);
        });
        router.get(route("tenant.agendamentos.index"), params, {
            preserveState: true,
        });
    };

    const cancelar = async (id: number) => {
        const ok = await confirm({
            title: "Cancelar agendamento",
            message:
                "O agendamento será marcado como cancelado. Deseja continuar?",
            confirmLabel: "Cancelar agendamento",
            variant: "warning",
        });
        if (ok) router.patch(route("tenant.agendamentos.cancelar", id));
    };

    const encerrarSerie = async (id: number) => {
        const ok = await confirm({
            title: "Encerrar horário fixo",
            message:
                "Este agendamento e todos os próximos deste horário fixo serão cancelados. Deseja continuar?",
            confirmLabel: "Encerrar horário fixo",
            variant: "warning",
        });
        if (ok) router.patch(route("tenant.agendamentos.cancelar", id), { escopo: "serie" });
    };

    const concluir = async (id: number) => {
        const ok = await confirm({
            title: "Marcar como concluído",
            message: "Confirmar que este atendimento foi realizado?",
            confirmLabel: "Concluir",
            variant: "default",
        });
        if (ok) router.patch(route("tenant.agendamentos.concluir", id));
    };

    const marcarFalta = async (id: number) => {
        const ok = await confirm({
            title: "Marcar falta",
            message: "Registrar que o cliente não compareceu a este atendimento?",
            confirmLabel: "Marcar falta",
            variant: "warning",
        });
        if (ok) router.patch(route("tenant.agendamentos.no-show", id));
    };

    const excluir = async (id: number) => {
        const ok = await confirm({
            title: "Excluir agendamento",
            message:
                "Esta ação remove o registro permanentemente e não pode ser desfeita.",
            confirmLabel: "Excluir",
            variant: "danger",
        });
        if (ok) router.delete(route("tenant.agendamentos.destroy", id));
    };

    const rotuloNovo = tenant.tipo_servico === "quadra" ? "Nova reserva" : "Novo agendamento";
    const filtrosAtivos = [filtros.data, filtros.recurso_id, filtros.status].filter(Boolean).length;
    const ocultoNoCelular = filtrosAbertos ? "" : "hidden lg:block";

    return (
        <AppLayout
            title="Agenda"
            subtitle="Todos os agendamentos: confirmados, concluídos e cancelados"
            headerActions={podeCriarReserva ? (
                // No celular o "+" da barra de baixo já cria; aqui fica só no computador.
                <button type="button" onClick={() => setModalAberto(true)} className="btn-primary hidden min-h-10 text-xs lg:inline-flex">
                    <span className="text-base leading-none">+</span> {rotuloNovo}
                </button>
            ) : undefined}
        >
            <Head title="Agenda — Lista" />
            {confirmModal}

            <AgendaViewTabs active="list" />

            {/* Filtros */}
            <form
                onSubmit={filtrar}
                className="card mb-5 grid grid-cols-1 gap-3 p-4 sm:grid-cols-2 lg:flex lg:flex-wrap lg:items-end"
            >
                <div className={ocultoNoCelular}>
                    <label className="label mb-1" htmlFor="filtro-agenda-data">Data</label>
                    <input
                        id="filtro-agenda-data"
                        type="date"
                        name="data"
                        defaultValue={filtros.data ?? ""}
                        className="input"
                    />
                </div>
                {recursos.length > 0 && (
                <div className={ocultoNoCelular}>
                    <label className="label mb-1" htmlFor="filtro-agenda-recurso">{agenda.recurso}</label>
                    <select
                        id="filtro-agenda-recurso"
                        name="recurso_id"
                        defaultValue={filtros.recurso_id ?? ""}
                        className="input"
                    >
                        <option value="">Todos</option>
                        {recursos.map((r) => (
                            <option key={r.id} value={r.id}>
                                {r.nome}
                            </option>
                        ))}
                    </select>
                </div>
                )}
                <div className={ocultoNoCelular}>
                    <label className="label mb-1" htmlFor="filtro-agenda-status">Status</label>
                    <select
                        id="filtro-agenda-status"
                        name="status"
                        defaultValue={filtros.status ?? ""}
                        className="input"
                    >
                        <option value="">Todos</option>
                        <option value="confirmado">Confirmado</option>
                        <option value="concluido">Concluído</option>
                        <option value="cancelado">Cancelado</option>
                    </select>
                </div>
                <div className="min-w-0 sm:col-span-2 lg:min-w-[160px] lg:flex-1">
                    <label className="label mb-1" htmlFor="filtro-agenda-busca">Busca</label>
                    <div className="flex gap-2">
                        <input
                            id="filtro-agenda-busca"
                            type="search"
                            name="busca"
                            defaultValue={filtros.busca ?? ""}
                            placeholder="Nome ou telefone"
                            className="input min-w-0 flex-1"
                        />
                        <button
                            type="button"
                            onClick={() => setFiltrosAbertos(aberto => !aberto)}
                            aria-expanded={filtrosAbertos}
                            className="btn-secondary min-h-11 shrink-0 px-3 text-xs lg:hidden"
                        >
                            Filtros{filtrosAtivos > 0 ? ` (${filtrosAtivos})` : ""}
                        </button>
                    </div>
                </div>
                <div className={`gap-2 sm:col-span-2 lg:col-span-1 ${filtrosAbertos ? "flex" : "hidden lg:flex"}`}>
                    <button type="submit" className="btn-primary min-h-11 flex-1 lg:flex-none">
                        Filtrar
                    </button>
                    <button
                        type="button"
                        onClick={() =>
                            router.get(route("tenant.agendamentos.index"))
                        }
                        className="btn-secondary min-h-11 flex-1 lg:flex-none"
                    >
                        Limpar
                    </button>
                </div>
            </form>

            {/* Tabela */}
            <div className="card overflow-hidden">
                <div className="anim-list divide-y divide-(--border) lg:hidden" style={{ borderColor: "var(--border)" }}>
                    {agendamentos.data.length === 0 ? (
                        <div className="flex flex-col items-center gap-2 px-5 py-12 text-center">
                            <p className="text-sm font-medium text-primary">Nenhum agendamento encontrado</p>
                            <p className="text-xs" style={{ color: "var(--text-3)" }}>Ajuste os filtros ou crie um agendamento.</p>
                            {podeCriarReserva ? (
                                <button type="button" onClick={() => setModalAberto(true)} className="btn-primary mt-2 min-h-11">
                                    Criar agendamento
                                </button>
                            ) : (
                                <Link href={rotaConfiguracaoAgenda} className="btn-primary mt-2 min-h-11">
                                    {tenant.tipo_servico === "quadra" ? "Cadastrar primeira quadra" : "Configurar agenda"}
                                </Link>
                            )}
                        </div>
                    ) : agendamentos.data.map((a) => {
                        const inicio = a.data_hora ?? a.inicio;
                        return (
                            <article
                                key={a.id}
                                className="cursor-pointer p-4 transition-colors hover:bg-surface-2"
                                onClick={() => setAgendamentoEditando(a)}
                            >
                                <div className="flex items-start gap-3">
                                    <div className="flex h-12 w-12 shrink-0 flex-col items-center justify-center rounded-xl" style={{ background: "var(--bg-surface-2)", border: "1px solid var(--border)" }}>
                                        <span className="text-[10px] font-semibold uppercase leading-none" style={{ color: "var(--text-3)" }}>{partesData(inicio).mes}</span>
                                        <span className="mt-1 text-base font-semibold leading-none text-primary">{partesData(inicio).dia}</span>
                                    </div>
                                    <div className="min-w-0 flex-1">
                                        <div className="flex items-start justify-between gap-2">
                                            <p className="truncate text-sm font-semibold text-primary">{a.cliente_nome}</p>
                                            <span className={`badge shrink-0 ${statusBadge(a)}`}>{statusLabel(a)}</span>
                                        </div>
                                        <p className="mt-0.5 text-xs" style={{ color: "var(--text-2)" }}>
                                            <span className="font-semibold text-primary">{fmtHora(inicio)}</span>
                                            <span aria-hidden="true"> · </span>
                                            {formatarTelefone(a.cliente_telefone)}
                                        </p>
                                        <div className="mt-2 flex min-w-0 items-center gap-2 text-xs" style={{ color: "var(--text-2)" }}>
                                            <span className="h-2 w-2 shrink-0 rounded-full" style={{ background: corRecurso(a) }} />
                                            <span className="truncate">
                                                {nomeRecurso(a)}
                                                {(a.servicos_nome ?? a.servico?.nome) && <> · {a.servicos_nome ?? a.servico?.nome}</>}
                                            </span>
                                        </div>
                                        <div className="mt-1 flex items-center justify-between gap-2">
                                            <p className="text-xs" style={{ color: "var(--text-3)" }}>
                                                {a.fim ? duracaoMin(a.inicio, a.fim) : (a.duracao_minutos ?? "—")} min · {rotuloOrigem(a.origem)}{a.serie_id ? " · Horário fixo" : ""}
                                            </p>
                                            <div className="shrink-0" onClick={e => e.stopPropagation()}>
                                                <AcoesAgendamento
                                                    agendamento={a}
                                                    onEditar={() => setAgendamentoEditando(a)}
                                                    onConcluir={() => concluir(a.id)}
                                                    onMarcarFalta={() => marcarFalta(a.id)}
                                                    onCancelar={() => cancelar(a.id)}
                                                    onEncerrarSerie={() => encerrarSerie(a.id)}
                                                    onExcluir={() => excluir(a.id)}
                                                />
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </article>
                        );
                    })}
                </div>

                <div className="hidden overflow-x-auto overscroll-x-contain lg:block">
                    <table className="w-full min-w-[1120px] text-sm">
                        <colgroup>
                            <col className="w-[16%]" />
                            <col className="w-[17%]" />
                            <col className="w-[15%]" />
                            <col className="w-[8%]" />
                            <col className="w-[9%]" />
                            <col className="w-[9%]" />
                            <col className="w-[11%]" />
                            <col className="w-[15%]" />
                        </colgroup>
                        <thead>
                            <tr
                                style={{
                                    borderBottom: "1px solid var(--border)",
                                    background: "var(--bg-surface-2)",
                                }}
                            >
                                {[
                                    "Cliente",
                                    agenda.modo === "recurso" ? agenda.recurso : agenda.profissional,
                                    "Início",
                                    "Duração",
                                    "Valor",
                                    "Origem",
                                    "Status",
                                    "Ações",
                                ].map((h) => (
                                    <th
                                        key={h}
                                        className={`px-4 py-3 text-xs font-semibold ${h === "Ações" ? "text-right" : "text-left"}`}
                                        style={{ color: "var(--text-3)" }}
                                    >
                                        {h}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody className="anim-list">
                            {agendamentos.data.length === 0 ? (
                                <tr>
                                    <td
                                        colSpan={8}
                                        className="px-4 py-14 text-center"
                                    >
                                        <div className="flex flex-col items-center gap-2">
                                            <svg
                                                width={20}
                                                height={20}
                                                viewBox="0 0 24 24"
                                                fill="none"
                                                stroke="currentColor"
                                                strokeWidth="1.5"
                                                strokeLinecap="round"
                                                strokeLinejoin="round"
                                                style={{
                                                    color: "var(--text-3)",
                                                }}
                                            >
                                                <rect
                                                    x="3"
                                                    y="4"
                                                    width="18"
                                                    height="18"
                                                    rx="2"
                                                    ry="2"
                                                />
                                                <line
                                                    x1="16"
                                                    y1="2"
                                                    x2="16"
                                                    y2="6"
                                                />
                                                <line
                                                    x1="8"
                                                    y1="2"
                                                    x2="8"
                                                    y2="6"
                                                />
                                                <line
                                                    x1="3"
                                                    y1="10"
                                                    x2="21"
                                                    y2="10"
                                                />
                                            </svg>
                                            <p className="text-sm font-medium text-primary">
                                                Nenhum agendamento encontrado
                                            </p>
                                            <p
                                                className="text-xs"
                                                style={{ color: "var(--text-3)" }}
                                            >
                                                Ajuste os filtros ou crie um agendamento.
                                            </p>
                                            {podeCriarReserva ? (
                                                <button
                                                    type="button"
                                                    onClick={() => setModalAberto(true)}
                                                    className="btn-primary mt-2 min-h-11"
                                                >
                                                    Criar agendamento
                                                </button>
                                            ) : (
                                                <Link href={rotaConfiguracaoAgenda} className="btn-primary mt-2 min-h-11">
                                                    {tenant.tipo_servico === "quadra" ? "Cadastrar primeira quadra" : "Configurar agenda"}
                                                </Link>
                                            )}
                                        </div>
                                    </td>
                                </tr>
                            ) : (
                                agendamentos.data.map((a) => (
                                    <tr
                                        key={a.id}
                                        className="table-row-hover cursor-pointer"
                                        onClick={() => setAgendamentoEditando(a)}
                                        title="Clique para ver e editar"
                                        style={{
                                            borderBottom:
                                                "1px solid var(--border)",
                                        }}
                                    >
                                        <td className="px-4 py-3">
                                            <p className="font-medium text-primary">
                                                {a.cliente_nome}
                                            </p>
                                            <p
                                                className="text-xs"
                                                style={{
                                                    color: "var(--text-3)",
                                                }}
                                            >
                                                {formatarTelefone(a.cliente_telefone)}
                                            </p>
                                        </td>
                                        <td
                                            className="px-4 py-3"
                                            style={{ color: "var(--text-2)" }}
                                        >
                                            <div className="flex items-center gap-2">
                                                <span className="h-2.5 w-2.5 shrink-0 rounded-full" style={{ background: corRecurso(a) }} />
                                                <p className="truncate">
                                                    {a.recurso?.nome ?? a.profissional?.nome ?? "—"}
                                                </p>
                                            </div>
                                            {(a.servicos_nome ?? a.servico?.nome) && (
                                                <p
                                                    className="text-xs"
                                                    style={{
                                                        color: "var(--text-3)",
                                                    }}
                                                >
                                                    {a.servicos_nome ?? a.servico?.nome}
                                                </p>
                                            )}
                                        </td>
                                        <td
                                            className="px-4 py-3 whitespace-nowrap"
                                            style={{ color: "var(--text-2)" }}
                                        >
                                            {fmtDt(a.data_hora ?? a.inicio)}
                                        </td>
                                        <td
                                            className="px-4 py-3"
                                            style={{ color: "var(--text-3)" }}
                                        >
                                            {a.fim
                                                ? duracaoMin(a.inicio, a.fim)
                                                : (a.duracao_minutos ?? "—")}{" "}
                                            min
                                        </td>
                                        <td
                                            className="px-4 py-3"
                                            style={{ color: "var(--text-2)" }}
                                        >
                                            {a.valor_total
                                                ? Number(
                                                      a.valor_total,
                                                  ).toLocaleString("pt-BR", {
                                                      style: "currency",
                                                      currency: "BRL",
                                                  })
                                                : "—"}
                                        </td>
                                        <td className="px-4 py-3">
                                            <span className={`badge ${badgeOrigem(a.origem)}`}>
                                                {rotuloOrigem(a.origem)}{a.serie_id ? " · Horário fixo" : ""}
                                            </span>
                                        </td>
                                        <td className="px-4 py-3">
                                            <span className={`badge ${statusBadge(a)}`}>
                                                {statusLabel(a)}
                                            </span>
                                        </td>
                                        <td className="px-4 py-3">
                                            <AcoesAgendamento
                                                agendamento={a}
                                                onEditar={() => setAgendamentoEditando(a)}
                                                onConcluir={() => concluir(a.id)}
                                        onMarcarFalta={() => marcarFalta(a.id)}
                                                onCancelar={() => cancelar(a.id)}
                                                    onEncerrarSerie={() => encerrarSerie(a.id)}
                                                onExcluir={() => excluir(a.id)}
                                            />
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>

                {/* Paginação */}
                {agendamentos.last_page > 1 && (
                    <div
                        className="flex gap-1 overflow-x-auto px-4 py-3"
                        style={{ borderTop: "1px solid var(--border)" }}
                    >
                        {agendamentos.links.map((link, i) => (
                            <button
                                key={i}
                                disabled={!link.url}
                                onClick={() =>
                                    link.url &&
                                    router.get(
                                        link.url,
                                        {},
                                        { preserveState: true },
                                    )
                                }
                                className="rounded-lg border px-3 py-1.5 text-xs font-medium transition-colors disabled:opacity-40"
                                style={
                                    link.active
                                        ? {
                                              background: "var(--accent)",
                                              borderColor: "var(--accent)",
                                              color: "white",
                                          }
                                        : {
                                              borderColor:
                                                  "var(--border-strong)",
                                              color: "var(--text-2)",
                                          }
                                }
                                dangerouslySetInnerHTML={{ __html: link.label }}
                            />
                        ))}
                    </div>
                )}
            </div>

            {/* FAB */}
            {podeCriarReserva && (
                <button
                    onClick={() => setModalAberto(true)}
                    className="fixed bottom-7 right-7 z-20 hidden items-center justify-center gap-2 rounded-full px-5 py-3 text-sm font-semibold text-(--accent-contrast) shadow-lg transition-all hover:scale-105 hover:brightness-110 lg:flex"
                    style={{
                        background: "var(--accent)",
                        boxShadow: "0 4px 20px rgba(99,102,241,0.4)",
                    }}
                >
                    <span className="text-xl leading-none sm:text-base sm:leading-6">+</span>
                    <span className="hidden sm:inline">{tenant.tipo_servico === "quadra" ? "Nova reserva" : "Novo agendamento"}</span>
                </button>
            )}

            {modalAberto && podeCriarReserva && (
                <NovaReservaModal
                    recursos={recursos}
                    profissionais={profissionais}
                    servicos={servicos}
                    agenda={agenda}
                    clienteInicial={clienteInicial}
                    onClose={() => setModalAberto(false)}
                />
            )}
            {agendamentoEditando && (
                <EditarReservaModal
                    // Depois de gerar o sinal a página recarrega; usa a versão atualizada.
                    agendamento={agendamentos.data.find(a => a.id === agendamentoEditando.id) ?? agendamentoEditando}
                    recursos={recursos}
                    tenant={tenant}
                    sinalDisponivel={sinalDisponivel}
                    onClose={() => setAgendamentoEditando(null)}
                />
            )}
        </AppLayout>
    );
}
