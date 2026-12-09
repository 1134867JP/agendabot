import { useForm } from '@inertiajs/react';
import RepeticaoCampos, { Repeticao } from '@/Components/Agenda/RepeticaoCampos';
import { useArrastarParaFechar } from '@/hooks/useArrastarParaFechar';
import { useState, useEffect, useRef } from 'react';
import ServicosCombo from '@/Components/ServicosCombo';
import { Recurso } from '@/types';
import { AgendamentosPageProps } from './tipos';

// ─── Modal de nova reserva ────────────────────────────────────────────────────

export function NovaReservaModal({
    recursos,
    profissionais,
    servicos,
    agenda,
    clienteInicial,
    onClose,
}: {
    recursos: Recurso[];
    profissionais: AgendamentosPageProps["profissionais"];
    servicos: AgendamentosPageProps["servicos"];
    agenda: AgendamentosPageProps['agenda'];
    clienteInicial: AgendamentosPageProps["clienteInicial"];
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
