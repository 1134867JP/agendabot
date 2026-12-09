import { Link, useForm } from '@inertiajs/react';
import { useArrastarParaFechar } from '@/hooks/useArrastarParaFechar';
import { useState, useEffect } from 'react';
import { Agendamento, Recurso, Tenant } from '@/types';

// ─── Modal de edição ─────────────────────────────────────────────────────────

export function toLocalInput(iso: string) {
    if (!iso) return "";
    return new Date(iso)
        .toLocaleString("sv-SE", { timeZone: "America/Sao_Paulo" })
        .slice(0, 16)
        .replace(" ", "T");
}

export function SinalPix({ agendamento, disponivel }: { agendamento: Agendamento; disponivel: boolean }) {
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

export function EditarReservaModal({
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
