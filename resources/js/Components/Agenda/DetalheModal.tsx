import { useState, useEffect, useRef } from 'react';
import Modal from '@/Components/Modal';
import StatusBadge from '@/Components/UI/StatusBadge';
import { rotuloOrigem } from '@/lib/origem';
import { AgendamentoCalendario } from './tipos';
import { fmtHora, isValidPhone, normalizePhone, professionalColor, slotColor, toLocalDateTimeInput } from './utils';

// ─── Detail Modal ─────────────────────────────────────────────────────────────

export function DetalheModal({
    detalhe,
    onClose,
    onConcluir,
    onMarcarFalta,
    onCancelar,
    onSalvar,
}: {
    detalhe: AgendamentoCalendario;
    onClose: () => void;
    onConcluir: (id: number) => void;
    onMarcarFalta: (id: number) => void;
    onCancelar: (id: number, escopo?: 'este' | 'serie') => void;
    onSalvar: (id: number, dados: { cliente_nome: string; cliente_telefone: string; inicio: string; fim: string; status: string }) => void;
}) {
    const [editando, setEditando]   = useState(false);
    const [salvando, setSalvando]   = useState(false);
    const [form, setForm] = useState({
        cliente_nome:     detalhe.title,
        cliente_telefone: detalhe.telefone,
        inicio:           toLocalDateTimeInput(detalhe.start),
        fim:              detalhe.end ? toLocalDateTimeInput(detalhe.end) : '',
        status:           detalhe.status,
    });
    const nomeRef = useRef<HTMLInputElement>(null);
    const telefoneValido = isValidPhone(form.cliente_telefone);
    // Falta só depois do horário de início; vale também para o que a rotina já concluiu.
    const podeMarcarFalta = !detalhe.no_show
        && (detalhe.status === 'confirmado' || detalhe.status === 'concluido')
        && new Date(detalhe.start).getTime() < Date.now();

    useEffect(() => {
        if (editando) nomeRef.current?.focus();
    }, [editando]);

    const salvar = () => {
        setSalvando(true);
        onSalvar(detalhe.id, {
            cliente_nome:     form.cliente_nome,
            cliente_telefone: form.cliente_telefone,
            inicio:           form.inicio + ':00',
            fim:              form.fim + ':00',
            status:           form.status,
        });
    };

    const { accent } = slotColor(detalhe);

    return (
        <Modal show maxWidth="sm" onClose={onClose}>
            <div className="overflow-hidden">
                {/* Accent top bar */}
                <div style={{ height: 3, background: accent }} />

                <div className="p-6">
                    <div className="mb-4 flex items-start justify-between">
                        <div>
                            <h3 className="text-xl font-semibold text-primary font-titulo">
                                {editando ? 'Editar agendamento' : detalhe.title}
                            </h3>
                            {!editando && (
                                <p className="text-sm" style={{ color: 'var(--text-3)' }}>{detalhe.telefone}</p>
                            )}
                            {!editando && detalhe.serie_id && (
                                <span className="badge badge-blue mt-1">Horário fixo</span>
                            )}
                        </div>
                        <button
                            type="button"
                            onClick={onClose}
                            aria-label="Fechar detalhes do agendamento"
                            className="flex h-10 w-10 items-center justify-center rounded-full transition-colors hover:bg-(--bg-surface-2)"
                            style={{ color: 'var(--text-3)' }}
                        >
                            <svg width={14} height={14} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round">
                                <path d="M18 6L6 18M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    {editando ? (
                        <div className="space-y-3">
                            <div>
                                <label className="label mb-1" htmlFor="detalhe-agendamento-cliente">Nome do cliente</label>
                                <input id="detalhe-agendamento-cliente" ref={nomeRef} value={form.cliente_nome} onChange={e => setForm(f => ({ ...f, cliente_nome: e.target.value }))} className="input" />
                            </div>
                            <div>
                                <label className="label mb-1" htmlFor="detalhe-agendamento-telefone">Telefone</label>
                                <input
                                    id="detalhe-agendamento-telefone"
                                    value={form.cliente_telefone}
                                    onChange={e => setForm(f => ({ ...f, cliente_telefone: normalizePhone(e.target.value) }))}
                                    className="input"
                                    inputMode="tel"
                                    autoComplete="tel"
                                    maxLength={13}
                                    aria-invalid={!telefoneValido}
                                />
                                {!telefoneValido && (
                                    <p className="mt-1 text-xs" style={{ color: 'var(--danger-text)' }}>
                                        Informe o telefone com DDD, por exemplo: 54999999999.
                                    </p>
                                )}
                            </div>
                            <div>
                                <label className="label mb-1" htmlFor="detalhe-agendamento-inicio">Início</label>
                                <input id="detalhe-agendamento-inicio" type="datetime-local" value={form.inicio} onChange={e => setForm(f => ({ ...f, inicio: e.target.value }))} className="input" />
                            </div>
                            <div>
                                <label className="label mb-1" htmlFor="detalhe-agendamento-fim">Término</label>
                                <input id="detalhe-agendamento-fim" type="datetime-local" value={form.fim} onChange={e => setForm(f => ({ ...f, fim: e.target.value }))} className="input" />
                            </div>
                            <div>
                                <label className="label mb-1" htmlFor="detalhe-agendamento-status">Status</label>
                                <select id="detalhe-agendamento-status" value={form.status} onChange={e => setForm(f => ({ ...f, status: e.target.value as typeof f.status }))} className="input">
                                    <option value="confirmado">Confirmado</option>
                                    <option value="concluido">Concluído</option>
                                    <option value="cancelado">Cancelado</option>
                                </select>
                            </div>
                            <div className="flex gap-2 pt-1">
                                <button onClick={() => setEditando(false)} className="btn-secondary flex-1 justify-center text-xs py-2">Voltar</button>
                                <button
                                    onClick={salvar}
                                    disabled={salvando || !form.cliente_nome || !telefoneValido || !form.inicio || !form.fim}
                                    className="btn-primary flex-1 justify-center text-xs py-2"
                                >
                                    {salvando ? 'Salvando…' : 'Salvar'}
                                </button>
                            </div>
                        </div>
                    ) : (
                        <>
                            <div className="space-y-2 text-sm">
                                <div className="flex justify-between">
                                    <span style={{ color: 'var(--text-3)' }}>Horário</span>
                                    <span className="font-medium text-primary">{fmtHora(detalhe.start)} – {fmtHora(detalhe.end)}</span>
                                </div>
                                {detalhe.profissional_nome && (
                                    <div className="flex justify-between gap-4">
                                        <span style={{ color: 'var(--text-3)' }}>Profissional</span>
                                        <span className="flex items-center gap-1.5 text-right" style={{ color: 'var(--text-2)' }}>
                                            <span className="h-2 w-2 rounded-full" style={{ background: professionalColor(detalhe.profissional_id).accent }} />
                                            {detalhe.profissional_nome}
                                        </span>
                                    </div>
                                )}
                                {detalhe.servico_nome && (
                                    <div className="flex justify-between gap-4">
                                        <span style={{ color: 'var(--text-3)' }}>Serviço</span>
                                        <span className="text-right" style={{ color: 'var(--text-2)' }}>{detalhe.servico_nome}</span>
                                    </div>
                                )}
                                <div className="flex justify-between">
                                    <span style={{ color: 'var(--text-3)' }}>Origem</span>
                                    <span style={{ color: 'var(--text-2)' }}>
                                        {rotuloOrigem(detalhe.origem)}
                                    </span>
                                </div>
                                {detalhe.valor_total != null && (
                                    <div className="flex justify-between">
                                        <span style={{ color: 'var(--text-3)' }}>Valor</span>
                                        <span className="font-medium text-primary">
                                            {Number(detalhe.valor_total).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })}
                                        </span>
                                    </div>
                                )}
                                <div className="flex justify-between">
                                    <span style={{ color: 'var(--text-3)' }}>Status</span>
                                    <StatusBadge tone={detalhe.no_show ? 'warning' : detalhe.status === 'confirmado' ? 'success' : detalhe.status === 'cancelado' ? 'danger' : 'neutral'} dot>
                                        {detalhe.no_show ? 'faltou' : detalhe.status}
                                    </StatusBadge>
                                </div>
                            </div>

                            <div className="mt-5 flex flex-wrap gap-2">
                                <a href={`tel:${detalhe.telefone}`} className="btn-secondary flex-1 justify-center text-xs py-2">
                                    Ligar
                                </a>
                                <button onClick={() => setEditando(true)} className="btn-secondary flex-1 justify-center text-xs py-2">
                                    Editar
                                </button>
                                {podeMarcarFalta && (
                                    <button onClick={() => onMarcarFalta(detalhe.id)} className="btn-secondary flex-1 justify-center text-xs py-2">
                                        Marcar falta
                                    </button>
                                )}
                                {detalhe.status === 'confirmado' && (
                                    <>
                                        <button onClick={() => onConcluir(detalhe.id)} className="btn-secondary flex-1 justify-center text-xs py-2">
                                            Concluir
                                        </button>
                                        {detalhe.serie_id ? (
                                            <>
                                                <button onClick={() => onCancelar(detalhe.id, 'este')} className="btn-danger flex-1 justify-center text-xs py-2">
                                                    Cancelar só este
                                                </button>
                                                <button
                                                    onClick={() => {
                                                        if (window.confirm('Cancelar este e todos os próximos horários fixos deste cliente?')) onCancelar(detalhe.id, 'serie');
                                                    }}
                                                    className="btn-danger w-full justify-center text-xs py-2"
                                                >
                                                    Encerrar horário fixo
                                                </button>
                                            </>
                                        ) : (
                                            <button onClick={() => onCancelar(detalhe.id)} className="btn-danger flex-1 justify-center text-xs py-2">
                                                Cancelar
                                            </button>
                                        )}
                                    </>
                                )}
                            </div>
                        </>
                    )}
                </div>
            </div>
        </Modal>
    );
}
