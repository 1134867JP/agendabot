import { Head, Link, router, useForm } from "@inertiajs/react";
import RepeticaoCampos, { Repeticao } from "@/Components/Agenda/RepeticaoCampos";
import { useArrastarParaFechar } from "@/hooks/useArrastarParaFechar";
import { corDaEquipe } from "@/lib/coresEquipe";
import { useState, useEffect, useRef } from "react";
import { createPortal } from "react-dom";
import AppLayout from "@/Layouts/AppLayout";
import AgendaViewTabs from "@/Components/AgendaViewTabs";
import ServicosCombo, { ServicoComboOpcao } from "@/Components/ServicosCombo";
import { PageProps, Agendamento, Recurso, PaginatedData, Tenant } from "@/types";
import { useConfirm } from "@/hooks/useConfirm";
import { formatarTelefone } from "@/lib/telefone";
import { badgeOrigem, rotuloOrigem } from "@/lib/origem";

interface Props extends PageProps {
    tenant: Tenant;
    agendamentos: PaginatedData<Agendamento>;
    recursos: Recurso[];
    profissionais: { id: number; nome: string }[];
    agenda: { profissional: string; profissionais: string; recurso: string; recursos: string; modo: 'profissional' | 'recurso' | 'combinada' };
    servicos: (ServicoComboOpcao & {
        recurso_ids: number[];
        requer_profissional: boolean;
        requer_recurso: boolean;
    })[];
    clienteInicial: { nome: string; telefone: string } | null;
    sinalDisponivel: boolean;
    filtros: {
        data?: string;
        recurso_id?: string;
        status?: string;
        busca?: string;
    };
}

const STATUS_BADGE: Record<string, string> = {
    confirmado: "badge-green",
    agendado: "badge-green",
    cancelado: "badge-red",
    concluido: "badge-gray",
};
const STATUS_LABEL: Record<string, string> = {
    confirmado: "Confirmado",
    agendado: "Confirmado",
    cancelado: "Cancelado",
    concluido: "Concluído",
};

/** Falta fica com status "concluido" + no_show; na lista aparece como "Faltou". */
function statusBadge(a: Agendamento): string {
    return a.no_show ? "badge-amber" : (STATUS_BADGE[a.status] ?? "badge-gray");
}
function statusLabel(a: Agendamento): string {
    return a.no_show ? "Faltou" : (STATUS_LABEL[a.status] ?? a.status);
}

function fmtDt(iso: string) {
    return new Date(iso).toLocaleString("pt-BR", {
        day: "2-digit",
        month: "2-digit",
        year: "2-digit",
        hour: "2-digit",
        minute: "2-digit",
        timeZone: "America/Sao_Paulo",
    });
}
function duracaoMin(a: string, b: string) {
    return Math.round((new Date(b).getTime() - new Date(a).getTime()) / 60000);
}

const RECURSO_CORES = [
    "#5cc98f",
    "#818cf8",
    "#f59e0b",
    "#f472b6",
    "#38bdf8",
    "#a3e635",
];

function nomeRecurso(a: Agendamento) {
    return a.recurso?.nome ?? a.profissional?.nome ?? "Sem profissional";
}

function corRecurso(a: Agendamento) {
    // Mesma cor do calendário: a do profissional; sem profissional, a do espaço.
    return corDaEquipe(a.profissional?.id ?? a.recurso?.id).accent;
}

/** Dia e mês abreviado para o selo de data ("10" e "dez"), no fuso do Brasil. */
function partesData(iso: string): { dia: string; mes: string } {
    const d = new Date(iso);
    return {
        dia: d.toLocaleDateString("pt-BR", { day: "2-digit", timeZone: "America/Sao_Paulo" }),
        mes: d.toLocaleDateString("pt-BR", { month: "short", timeZone: "America/Sao_Paulo" }).replace(".", ""),
    };
}

function fmtHora(iso: string) {
    return new Date(iso).toLocaleTimeString("pt-BR", {
        hour: "2-digit",
        minute: "2-digit",
        timeZone: "America/Sao_Paulo",
    });
}

function AcoesAgendamento({
    agendamento,
    onEditar,
    onConcluir,
    onMarcarFalta,
    onCancelar,
    onEncerrarSerie,
    onExcluir,
}: {
    agendamento: Agendamento;
    onEditar: () => void;
    onConcluir: () => void;
    onMarcarFalta: () => void;
    onCancelar: () => void;
    onEncerrarSerie: () => void;
    onExcluir: () => void;
}) {
    const [aberto, setAberto] = useState(false);
    const [posicao, setPosicao] = useState({ top: 0, left: 0 });
    const botaoRef = useRef<HTMLButtonElement>(null);
    const menuRef = useRef<HTMLDivElement>(null);
    const ativo = agendamento.status === "confirmado" || agendamento.status === "agendado";
    // Falta só faz sentido depois do horário; vale também para o que a rotina já concluiu.
    const podeMarcarFalta = !agendamento.no_show
        && (ativo || agendamento.status === "concluido")
        && new Date(agendamento.inicio).getTime() < Date.now();

    const alternarMenu = () => {
        if (!aberto && botaoRef.current) {
            const rect = botaoRef.current.getBoundingClientRect();
            const largura = 184;
            setPosicao({
                top: rect.bottom + 6,
                left: Math.max(12, Math.min(rect.right - largura, window.innerWidth - largura - 12)),
            });
        }
        setAberto((valor) => !valor);
    };

    useEffect(() => {
        if (!aberto) return;

        const fechar = (event: MouseEvent) => {
            const alvo = event.target as Node;
            if (!menuRef.current?.contains(alvo) && !botaoRef.current?.contains(alvo)) {
                setAberto(false);
            }
        };
        const fecharAoMover = () => setAberto(false);

        document.addEventListener("mousedown", fechar);
        window.addEventListener("resize", fecharAoMover);
        window.addEventListener("scroll", fecharAoMover, true);
        return () => {
            document.removeEventListener("mousedown", fechar);
            window.removeEventListener("resize", fecharAoMover);
            window.removeEventListener("scroll", fecharAoMover, true);
        };
    }, [aberto]);

    return (
        <div className="flex items-center justify-end gap-2 whitespace-nowrap" onClick={(event) => event.stopPropagation()}>
            <button
                ref={botaoRef}
                type="button"
                onClick={alternarMenu}
                aria-expanded={aberto}
                aria-haspopup="menu"
                aria-label={`Ações do agendamento de ${agendamento.cliente_nome}`}
                title="Ações"
                className="flex h-9 w-9 items-center justify-center rounded-lg transition-colors hover:bg-surface-2"
                style={{ color: "var(--text-2)", border: "1px solid var(--border-strong)" }}
            >
                <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                    <circle cx="5" cy="12" r="1.8" /><circle cx="12" cy="12" r="1.8" /><circle cx="19" cy="12" r="1.8" />
                </svg>
            </button>
            {aberto && createPortal(
                <div
                    ref={menuRef}
                    className="fixed z-100 w-[184px] rounded-xl p-1.5 shadow-2xl"
                    style={{
                        top: posicao.top,
                        left: posicao.left,
                        background: "var(--bg-surface)",
                        border: "1px solid var(--border-strong)",
                    }}
                    role="menu"
                >
                    <button type="button" onClick={() => { setAberto(false); onEditar(); }} className="w-full rounded-lg px-3 py-2 text-left text-xs font-medium transition-colors hover:bg-surface-2" style={{ color: "var(--text-2)" }} role="menuitem">
                        Editar
                    </button>
                    {podeMarcarFalta && (
                        <button type="button" onClick={() => { setAberto(false); onMarcarFalta(); }} className="w-full rounded-lg px-3 py-2 text-left text-xs font-medium transition-colors hover:bg-surface-2" style={{ color: "var(--text-2)" }} role="menuitem">
                            Marcar falta
                        </button>
                    )}
                    {ativo && (
                        <>
                            <button type="button" onClick={() => { setAberto(false); onConcluir(); }} className="w-full rounded-lg px-3 py-2 text-left text-xs font-medium transition-colors hover:bg-surface-2" style={{ color: "var(--text-2)" }} role="menuitem">
                                Marcar como concluído
                            </button>
                            <button type="button" onClick={() => { setAberto(false); onCancelar(); }} className="w-full rounded-lg px-3 py-2 text-left text-xs font-medium transition-colors hover:bg-red-500/10" style={{ color: "var(--danger-text)" }} role="menuitem">
                                {agendamento.serie_id ? "Cancelar só este" : "Cancelar agendamento"}
                            </button>
                            {agendamento.serie_id && (
                                <button type="button" onClick={() => { setAberto(false); onEncerrarSerie(); }} className="w-full rounded-lg px-3 py-2 text-left text-xs font-medium transition-colors hover:bg-red-500/10" style={{ color: "var(--danger-text)" }} role="menuitem">
                                    Encerrar horário fixo
                                </button>
                            )}
                        </>
                    )}
                    <div className="my-1" style={{ borderTop: "1px solid var(--border)" }} />
                    <button type="button" onClick={() => { setAberto(false); onExcluir(); }} className="w-full rounded-lg px-3 py-2 text-left text-xs font-medium transition-colors hover:bg-red-500/10" style={{ color: "var(--danger-text)" }} role="menuitem">
                        Excluir permanentemente
                    </button>
                </div>,
                document.body,
            )}
        </div>
    );
}

// ─── Modal de edição ─────────────────────────────────────────────────────────

function toLocalInput(iso: string) {
    if (!iso) return "";
    return new Date(iso)
        .toLocaleString("sv-SE", { timeZone: "America/Sao_Paulo" })
        .slice(0, 16)
        .replace(" ", "T");
}

function SinalPix({ agendamento, disponivel }: { agendamento: Agendamento; disponivel: boolean }) {
    const { data, setData, post, processing, errors } = useForm({ valor: "20", enviar_whatsapp: true });
    const [copiado, setCopiado] = useState(false);

    if (agendamento.status === "cancelado") return null;

    const link = agendamento.deposit_payment_url;
    const copiar = async () => {
        if (!link) return;
        try {
            await navigator.clipboard.writeText(link);
            setCopiado(true);
        } catch {
            /* o link continua visível para copiar manualmente */
        }
    };

    return (
        <div className="mt-5 rounded-xl p-4" style={{ border: "1px solid var(--border)", background: "var(--bg-surface-2)" }}>
            <p className="text-sm font-medium text-primary">Sinal via PIX</p>
            {agendamento.deposit_status === "paid" ? (
                <p className="mt-1 text-sm text-emerald-400">
                    Sinal de {Number(agendamento.deposit_amount ?? 0).toLocaleString("pt-BR", { style: "currency", currency: "BRL" })} pago.
                </p>
            ) : link ? (
                <div className="mt-2 space-y-2">
                    <p className="text-xs" style={{ color: "var(--text-3)" }}>
                        Aguardando pagamento de {Number(agendamento.deposit_amount ?? 0).toLocaleString("pt-BR", { style: "currency", currency: "BRL" })}.
                    </p>
                    <div className="flex gap-2">
                        <input id={`sinal-link-${agendamento.id}`} readOnly value={link} className="input min-w-0 flex-1 text-xs" onFocus={e => e.target.select()} />
                        <button type="button" onClick={copiar} className="btn-secondary shrink-0 text-xs">{copiado ? "Copiado" : "Copiar"}</button>
                    </div>
                </div>
            ) : !disponivel ? (
                <p className="mt-1 text-xs" style={{ color: "var(--text-3)" }}>
                    Para cobrar sinal, cadastre sua carteira Asaas em{" "}
                    <Link href={route("tenant.opcoes-extras.index")} className="underline">Configurações → Pagamentos</Link>.
                </p>
            ) : (
                <form
                    className="mt-2 space-y-2"
                    onSubmit={e => {
                        e.preventDefault();
                        post(route("tenant.agendamentos.sinal", agendamento.id), { preserveScroll: true });
                    }}
                >
                    <div className="flex items-end gap-2">
                        <div className="flex-1">
                            <label className="label mb-1" htmlFor={`sinal-valor-${agendamento.id}`}>Valor (R$)</label>
                            <input id={`sinal-valor-${agendamento.id}`} inputMode="decimal" value={data.valor} onChange={e => setData("valor", e.target.value.replace(",", "."))} className="input" />
                        </div>
                        <button type="submit" disabled={processing} className="btn-primary shrink-0">{processing ? "Gerando…" : "Cobrar sinal"}</button>
                    </div>
                    <label className="flex items-center gap-2 text-xs" style={{ color: "var(--text-2)" }}>
                        <input type="checkbox" checked={data.enviar_whatsapp} onChange={e => setData("enviar_whatsapp", e.target.checked)} />
                        Enviar o link do PIX ao cliente pelo WhatsApp
                    </label>
                    {errors.valor && <p className="text-xs text-red-400">{errors.valor}</p>}
                </form>
            )}
        </div>
    );
}

function EditarReservaModal({
    agendamento,
    recursos,
    tenant,
    sinalDisponivel,
    onClose,
}: {
    agendamento: Agendamento;
    recursos: Recurso[];
    tenant: Tenant;
    sinalDisponivel: boolean;
    onClose: () => void;
}) {
    const usaRecursos = tenant.tipo_servico === "quadra";
    const { data, setData, put, processing, errors } = useForm({
        recurso_id: (agendamento.recurso?.id ?? "") as number | string,
        cliente_nome: agendamento.cliente_nome,
        cliente_telefone: agendamento.cliente_telefone,
        inicio: toLocalInput(agendamento.inicio),
        fim: toLocalInput(agendamento.fim),
        observacoes: agendamento.observacoes ?? "",
        status: agendamento.status,
    });

    useEffect(() => {
        const onKey = (e: KeyboardEvent) => {
            if (e.key === "Escape") onClose();
        };
        document.addEventListener("keydown", onKey);
        return () => document.removeEventListener("keydown", onKey);
    }, [onClose]);

    const datePart = (s: string) => s?.split("T")[0] ?? "";
    const timePart = (s: string) => s?.split("T")[1]?.slice(0, 5) ?? "";

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        put(route("tenant.agendamentos.update", agendamento.id), {
            onSuccess: onClose,
        });
    };

    const [painel, setPainel] = useState<HTMLDivElement | null>(null);
    useArrastarParaFechar(painel, onClose);

    return (
        <div
            className="fixed inset-0 z-50 flex items-end justify-center bg-black/40 backdrop-blur-xs sm:items-center sm:px-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="modal-editar-reserva"
        >
            <div
                ref={setPainel}
                className="max-h-[92dvh] w-full max-w-md overflow-y-auto overscroll-contain rounded-t-2xl p-4 pb-[max(1rem,env(safe-area-inset-bottom))] shadow-2xl sm:rounded-2xl sm:p-7"
                style={{
                    background: "var(--bg-surface)",
                    border: "1px solid var(--border-strong)",
                }}
            >
                <div className="-mt-2 mb-2 flex justify-center sm:hidden" aria-hidden>
                    <span className="h-1 w-10 rounded-full" style={{ background: "var(--border-strong)" }} />
                </div>
                <div className="mb-5 flex items-start justify-between">
                    <h3
                        id="modal-editar-reserva"
                        style={{
                            fontFamily: "var(--font-titulo)", fontStretch: "112%",
                        }}
                        className="text-xl font-semibold text-primary"
                    >
                        Editar agendamento
                    </h3>
                    <button
                        type="button"
                        onClick={onClose}
                        style={{ color: "var(--text-3)" }}
                        className="flex h-10 w-10 items-center justify-center rounded-lg transition-colors hover:bg-(--bg-surface-2) hover:text-primary"
                        aria-label="Fechar"
                    >
                        ✕
                    </button>
                </div>

                <form onSubmit={submit} className="space-y-4">
                    {usaRecursos ? (
                        <div>
                            <label className="label mb-1" htmlFor="editar-agendamento-recurso">Recurso</label>
                            <select
                                id="editar-agendamento-recurso"
                                value={data.recurso_id}
                                onChange={(e) =>
                                    setData("recurso_id", e.target.value ? Number(e.target.value) : "")
                                }
                                className="input"
                            >
                                <option value="">Selecione o recurso</option>
                                {recursos.map((r) => (
                                    <option key={r.id} value={r.id}>
                                        {r.nome}
                                    </option>
                                ))}
                            </select>
                            {errors.recurso_id && (
                                <p className="mt-1 text-xs text-red-400">
                                    {errors.recurso_id}
                                </p>
                            )}
                        </div>
                    ) : (
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label className="label mb-1" htmlFor="editar-agendamento-servico">Serviço</label>
                                <input
                                    id="editar-agendamento-servico"
                                    value={agendamento.servicos_nome ?? agendamento.servico?.nome ?? "Sem serviço definido"}
                                    className="input"
                                    readOnly
                                />
                            </div>
                            <div>
                                <label className="label mb-1" htmlFor="editar-agendamento-profissional">Profissional</label>
                                <input
                                    id="editar-agendamento-profissional"
                                    value={agendamento.profissional?.nome ?? "Sem profissional definido"}
                                    className="input"
                                    readOnly
                                />
                            </div>
                        </div>
                    )}

                    <div className="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label className="label mb-1" htmlFor="editar-agendamento-cliente">
                                Nome do cliente
                            </label>
                            <input
                                id="editar-agendamento-cliente"
                                value={data.cliente_nome}
                                onChange={(e) =>
                                    setData("cliente_nome", e.target.value)
                                }
                                className="input"
                                required
                            />
                            {errors.cliente_nome && (
                                <p className="mt-1 text-xs text-red-400">
                                    {errors.cliente_nome}
                                </p>
                            )}
                        </div>
                        <div>
                            <label className="label mb-1" htmlFor="editar-agendamento-telefone">Telefone</label>
                            <input
                                id="editar-agendamento-telefone"
                                value={data.cliente_telefone}
                                onChange={(e) =>
                                    setData("cliente_telefone", e.target.value)
                                }
                                className="input"
                                required
                            />
                        </div>
                    </div>

                    <div className="grid gap-3 sm:grid-cols-3">
                        <div>
                            <label className="label mb-1" htmlFor="editar-agendamento-data">Data</label>
                            <input
                                id="editar-agendamento-data"
                                type="date"
                                value={datePart(data.inicio)}
                                onChange={(e) => {
                                    const d = e.target.value;
                                    setData(
                                        "inicio",
                                        `${d}T${timePart(data.inicio) || "09:00"}`,
                                    );
                                }}
                                className="input"
                                required
                            />
                        </div>
                        <div>
                            <label className="label mb-1" htmlFor="editar-agendamento-inicio">Início</label>
                            <input
                                id="editar-agendamento-inicio"
                                type="time"
                                value={timePart(data.inicio)}
                                onChange={(e) =>
                                    setData(
                                        "inicio",
                                        `${datePart(data.inicio)}T${e.target.value}`,
                                    )
                                }
                                className="input"
                                required
                            />
                            {errors.inicio && (
                                <p className="mt-1 text-xs text-red-400">
                                    {errors.inicio}
                                </p>
                            )}
                        </div>
                        <div>
                            <label className="label mb-1" htmlFor="editar-agendamento-fim">Fim</label>
                            <input
                                id="editar-agendamento-fim"
                                type="time"
                                value={timePart(data.fim)}
                                onChange={(e) =>
                                    setData(
                                        "fim",
                                        `${datePart(data.inicio)}T${e.target.value}`,
                                    )
                                }
                                className="input"
                                required
                            />
                            {errors.fim && (
                                <p className="mt-1 text-xs text-red-400">
                                    {errors.fim}
                                </p>
                            )}
                        </div>
                    </div>

                    <div className="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label className="label mb-1" htmlFor="editar-agendamento-status">Status</label>
                            <select
                                id="editar-agendamento-status"
                                value={data.status}
                                onChange={(e) =>
                                    setData("status", e.target.value as Agendamento["status"])
                                }
                                className="input"
                            >
                                <option value="confirmado">Confirmado</option>
                                <option value="concluido">Concluído</option>
                                <option value="cancelado">Cancelado</option>
                            </select>
                        </div>
                        <div>
                            <label className="label mb-1" htmlFor="editar-agendamento-observacoes">Observações</label>
                            <textarea
                                id="editar-agendamento-observacoes"
                                value={data.observacoes}
                                onChange={(e) =>
                                    setData("observacoes", e.target.value)
                                }
                                rows={2}
                                className="input"
                            />
                        </div>
                    </div>

                    <div className="flex flex-col-reverse gap-2 pt-1 sm:flex-row sm:justify-end">
                        <button
                            type="button"
                            onClick={onClose}
                            className="btn-secondary min-h-11 w-full sm:w-auto"
                        >
                            Cancelar
                        </button>
                        <button
                            type="submit"
                            disabled={processing}
                            className="btn-primary min-h-11 w-full sm:w-auto"
                        >
                            {processing ? "Salvando…" : "Salvar alterações"}
                        </button>
                    </div>
                </form>
                <SinalPix agendamento={agendamento} disponivel={sinalDisponivel} />
            </div>
        </div>
    );
}

// ─── Modal de nova reserva ────────────────────────────────────────────────────

function NovaReservaModal({
    recursos,
    profissionais,
    servicos,
    agenda,
    clienteInicial,
    onClose,
}: {
    recursos: Recurso[];
    profissionais: Props["profissionais"];
    servicos: Props["servicos"];
    agenda: Props['agenda'];
    clienteInicial: Props["clienteInicial"];
    onClose: () => void;
}) {
    const primeiroProfissional = profissionais[0]?.id ?? "";
    const primeiroRecurso = recursos[0]?.id ?? "";
    const { data, setData, post, processing, errors, transform } = useForm({
        recurso_id: primeiroRecurso as number | string,
        profissional_id: primeiroProfissional as number | string,
        servico_id: "" as number | string,
        servicos_extras: [] as number[],
        cliente_nome: clienteInicial?.nome ?? "",
        cliente_telefone: clienteInicial?.telefone ?? "",
        inicio: "",
        fim: "",
        observacoes: "",
        notificar_cliente: false as boolean,
        repetir: "" as Repeticao,
        repeticoes: "",
    });

    const [slots, setSlots] = useState<string[]>([]);
    const clienteNomeRef = useRef<HTMLInputElement>(null);

    useEffect(() => {
        clienteNomeRef.current?.focus();
        const onKey = (e: KeyboardEvent) => {
            if (e.key === "Escape") onClose();
        };
        document.addEventListener("keydown", onKey);
        return () => document.removeEventListener("keydown", onKey);
    }, [onClose]);

    const buscarSlots = async (
        tipo: "recurso" | "profissional",
        responsavelId: number | string,
        dataSelecionada: string,
    ) => {
        if (!responsavelId || !dataSelecionada) {
            setSlots([]);
            return;
        }
        try {
            const parametro = tipo === "profissional" ? "profissional_id" : "recurso_id";
            const res = await fetch(
                route("tenant.agenda.disponibilidade") +
                    `?${parametro}=${responsavelId}&data_inicio=${dataSelecionada}&data_fim=${dataSelecionada}`,
                { headers: { "X-Requested-With": "XMLHttpRequest" } },
            );
            const ags: { start: string }[] = await res.json();
            const ocupadas = new Set(
                ags.map((a) => parseInt(new Date(a.start).toLocaleString("en-US", { hour: "2-digit", hour12: false, timeZone: "America/Sao_Paulo" }), 10)),
            );
            setSlots(
                Array.from({ length: 15 }, (_, i) => i + 7)
                    .filter((h) => !ocupadas.has(h))
                    .map((h) => `${String(h).padStart(2, "0")}:00`),
            );
        } catch {
            /* ignore */
        }
    };

    const servicoSelecionado = servicos.find(servico => servico.id === Number(data.servico_id));
    const precisaProfissional = servicoSelecionado?.requer_profissional ?? agenda.modo !== 'recurso';
    const precisaRecurso = servicoSelecionado?.requer_recurso ?? agenda.modo === 'recurso';
    const servicosDisponiveis = servicos.filter((servico) =>
        (!data.profissional_id || servico.profissional_ids.length === 0 || servico.profissional_ids.includes(Number(data.profissional_id)))
        && (!data.recurso_id || servico.recurso_ids.length === 0 || servico.recurso_ids.includes(Number(data.recurso_id))),
    );

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        transform(d => ({
            ...d,
            servico_ids: d.servico_id ? [Number(d.servico_id), ...d.servicos_extras] : [],
            repetir: d.repetir || null,
            repeticoes: d.repetir && d.repeticoes ? Number(d.repeticoes) : null,
        }));
        post(route("tenant.agendamentos.store"), { onSuccess: onClose });
    };

    const datePart = (iso: string) => iso?.split("T")[0] ?? "";
    const timePart = (iso: string) => iso?.split("T")[1]?.slice(0, 5) ?? "";

    const [painel, setPainel] = useState<HTMLDivElement | null>(null);
    useArrastarParaFechar(painel, onClose);

    return (
        <div
            className="fixed inset-0 z-50 flex items-end justify-center bg-black/40 backdrop-blur-xs sm:items-center sm:px-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="modal-nova-reserva"
        >
            <div
                ref={setPainel}
                className="max-h-[92dvh] w-full max-w-md overflow-y-auto overscroll-contain rounded-t-2xl p-4 pb-[max(1rem,env(safe-area-inset-bottom))] shadow-2xl sm:rounded-2xl sm:p-7"
                style={{
                    background: "var(--bg-surface)",
                    border: "1px solid var(--border-strong)",
                }}
            >
                <div className="-mt-2 mb-2 flex justify-center sm:hidden" aria-hidden>
                    <span className="h-1 w-10 rounded-full" style={{ background: "var(--border-strong)" }} />
                </div>
                <div className="mb-5 flex items-start justify-between">
                    <h3
                        id="modal-nova-reserva"
                        style={{
                            fontFamily: "var(--font-titulo)", fontStretch: "112%",
                        }}
                        className="text-xl font-semibold text-primary"
                    >
                        {agenda.modo === 'recurso' ? 'Nova reserva' : 'Novo agendamento'}
                    </h3>
                    <button
                        type="button"
                        onClick={onClose}
                        style={{ color: "var(--text-3)" }}
                        className="flex h-10 w-10 items-center justify-center rounded-lg transition-colors hover:bg-(--bg-surface-2) hover:text-primary"
                        aria-label="Fechar"
                    >
                        ✕
                    </button>
                </div>

                <form onSubmit={submit} className="space-y-4">
                    {servicos.length > 0 && (
                        <div>
                            <label className="label mb-1" htmlFor="nova-reserva-servico">
                                Serviço
                            </label>
                            <select
                                id="nova-reserva-servico"
                                value={data.servico_id}
                                onChange={(e) => {
                                    const id = e.target.value ? Number(e.target.value) : "";
                                    setData((d) => ({
                                        ...d,
                                        servico_id: id,
                                        servicos_extras: d.servicos_extras.filter((extra) => extra !== id),
                                    }));
                                }}
                                className="input"
                            >
                                <option value="">Selecione o serviço</option>
                                {servicosDisponiveis.map((servico) => (
                                    <option key={servico.id} value={servico.id}>
                                        {servico.nome} · {servico.duracao_minutos} min
                                    </option>
                                ))}
                            </select>
                            <ServicosCombo
                                idPrefix="nova-reserva"
                                principalId={data.servico_id ? Number(data.servico_id) : null}
                                extras={data.servicos_extras}
                                onChange={(extras) => setData("servicos_extras", extras)}
                                opcoes={servicosDisponiveis}
                                todos={servicos}
                                profissionalId={data.profissional_id}
                            />
                            {errors.servico_id && (
                                <p className="mt-1 text-xs text-red-400">
                                    {errors.servico_id}
                                </p>
                            )}
                        </div>
                    )}

                    {precisaProfissional && (
                        <div>
                            <label className="label mb-1" htmlFor="nova-reserva-profissional">{agenda.profissional}</label>
                            <select id="nova-reserva-profissional" value={data.profissional_id} onChange={e => {
                                const profissional_id = e.target.value ? Number(e.target.value) : '';
                                setData('profissional_id', profissional_id);
                                if (datePart(data.inicio) && profissional_id) buscarSlots('profissional', profissional_id, datePart(data.inicio));
                            }} className="input" required>
                                <option value="">Selecione</option>
                                {profissionais.map(profissional => <option key={profissional.id} value={profissional.id}>{profissional.nome}</option>)}
                            </select>
                            {errors.profissional_id && <p className="mt-1 text-xs text-red-400">{errors.profissional_id}</p>}
                        </div>
                    )}
                    {precisaRecurso && (
                        <div>
                            <label className="label mb-1" htmlFor="nova-reserva-recurso">{agenda.recurso}</label>
                            <select id="nova-reserva-recurso" value={data.recurso_id} onChange={e => {
                                const recurso_id = e.target.value ? Number(e.target.value) : '';
                                setData('recurso_id', recurso_id);
                                if (datePart(data.inicio) && recurso_id && !precisaProfissional) buscarSlots('recurso', recurso_id, datePart(data.inicio));
                            }} className="input" required>
                                <option value="">Selecione</option>
                                {recursos.map(recurso => <option key={recurso.id} value={recurso.id}>{recurso.nome}</option>)}
                            </select>
                            {errors.recurso_id && <p className="mt-1 text-xs text-red-400">{errors.recurso_id}</p>}
                        </div>
                    )}

                    <div className="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label
                                className="label mb-1"
                                htmlFor="nova-reserva-nome"
                            >
                                Nome do cliente
                            </label>
                            <input
                                id="nova-reserva-nome"
                                ref={clienteNomeRef}
                                value={data.cliente_nome}
                                onChange={(e) =>
                                    setData("cliente_nome", e.target.value)
                                }
                                className="input"
                                placeholder="João Silva"
                                required
                            />
                            {errors.cliente_nome && (
                                <p className="mt-1 text-xs text-red-400">
                                    {errors.cliente_nome}
                                </p>
                            )}
                        </div>
                        <div>
                            <label
                                className="label mb-1"
                                htmlFor="nova-reserva-telefone"
                            >
                                Telefone
                            </label>
                            <input
                                id="nova-reserva-telefone"
                                value={data.cliente_telefone}
                                onChange={(e) =>
                                    setData("cliente_telefone", e.target.value)
                                }
                                className="input"
                                placeholder="55119…"
                                required
                            />
                            {errors.cliente_telefone && (
                                <p className="mt-1 text-xs text-red-400">
                                    {errors.cliente_telefone}
                                </p>
                            )}
                        </div>
                    </div>

                    <div className="grid gap-3 sm:grid-cols-3">
                        <div className="col-span-1">
                            <label htmlFor="nova-reserva-data" className="label mb-1">Data</label>
                            <input
                                id="nova-reserva-data"
                                type="date"
                                value={datePart(data.inicio)}
                                onChange={(e) => {
                                    const hora =
                                        timePart(data.inicio) || "09:00";
                                    setData(
                                        "inicio",
                                        `${e.target.value}T${hora}`,
                                    );
                                    if (data.profissional_id) {
                                        buscarSlots(
                                            "profissional",
                                            data.profissional_id,
                                            e.target.value,
                                        );
                                    } else if (data.recurso_id) {
                                        buscarSlots(
                                            "recurso",
                                            data.recurso_id,
                                            e.target.value,
                                        );
                                    }
                                }}
                                className="input"
                                required
                            />
                        </div>
                        <div>
                            <label htmlFor="nova-reserva-inicio" className="label mb-1">Início</label>
                            {slots.length > 0 ? (
                                <select
                                    id="nova-reserva-inicio"
                                    value={timePart(data.inicio)}
                                    onChange={(e) =>
                                        setData(
                                            "inicio",
                                            `${datePart(data.inicio)}T${e.target.value}`,
                                        )
                                    }
                                    className="input"
                                >
                                    <option value="">Selecione</option>
                                    {slots.map((s) => (
                                        <option key={s} value={s}>
                                            {s}
                                        </option>
                                    ))}
                                </select>
                            ) : (
                                <input
                                    id="nova-reserva-inicio"
                                    type="time"
                                    value={timePart(data.inicio)}
                                    onChange={(e) =>
                                        setData(
                                            "inicio",
                                            `${datePart(data.inicio)}T${e.target.value}`,
                                        )
                                    }
                                    className="input"
                                />
                            )}
                            {errors.inicio && (
                                <p className="mt-1 text-xs text-red-400">
                                    {errors.inicio}
                                </p>
                            )}
                        </div>
                        <div>
                            <label htmlFor="nova-reserva-fim" className="label mb-1">Fim</label>
                            <input
                                id="nova-reserva-fim"
                                type="time"
                                value={timePart(data.fim)}
                                onChange={(e) =>
                                    setData(
                                        "fim",
                                        `${datePart(data.inicio)}T${e.target.value}`,
                                    )
                                }
                                className="input"
                                required
                            />
                            {errors.fim && (
                                <p className="mt-1 text-xs text-red-400">
                                    {errors.fim}
                                </p>
                            )}
                        </div>
                    </div>

                    <div>
                        <label htmlFor="nova-reserva-observacoes" className="label mb-1">Observações</label>
                        <textarea
                            id="nova-reserva-observacoes"
                            value={data.observacoes}
                            onChange={(e) =>
                                setData("observacoes", e.target.value)
                            }
                            rows={2}
                            className="input"
                        />
                    </div>

                    <RepeticaoCampos
                        idPrefixo="nova-reserva"
                        repetir={data.repetir}
                        repeticoes={data.repeticoes}
                        onChange={(repetir, repeticoes) => setData(d => ({ ...d, repetir, repeticoes }))}
                    />
                    {errors.repeticoes && <p className="text-xs" style={{ color: "var(--danger-text)" }}>{errors.repeticoes}</p>}

                    <label
                        className="flex items-center gap-2 text-sm"
                        style={{ color: "var(--text-2)" }}
                    >
                        <input
                            type="checkbox"
                            checked={data.notificar_cliente}
                            onChange={(e) =>
                                setData("notificar_cliente", e.target.checked)
                            }
                            className="rounded-sm"
                        />
                        Notificar cliente via WhatsApp
                    </label>

                    <div className="flex flex-col-reverse gap-2 pt-1 sm:flex-row sm:justify-end">
                        <button
                            type="button"
                            onClick={onClose}
                            className="btn-secondary min-h-11 w-full sm:w-auto"
                        >
                            Cancelar
                        </button>
                        <button
                            type="submit"
                            disabled={processing}
                            className="btn-primary min-h-11 w-full sm:w-auto"
                        >
                            {processing ? "Salvando…" : "Confirmar reserva"}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    );
}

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
}: Props) {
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
