import Modal from '@/Components/Modal';
import ServicosCombo from '@/Components/ServicosCombo';
import { Recurso } from '@/types';
import RepeticaoCampos from './RepeticaoCampos';
import { ServicoAgenda } from './tipos';
import { CabecalhoModal, MensagemErro } from './ModalPartes';
import { NovoAgendamento } from './useNovoAgendamento';
import { descricaoServico, normalizePhone } from './utils';

interface Props {
    nova: NovoAgendamento;
    /** Quadras/salas em vez de profissionais: muda os textos ("reserva"). */
    usaRecursos: boolean;
    tipoEntidade: 'profissional' | 'recurso';
    /** Agenda que mistura profissional e recurso (ex.: sala + esteticista). */
    combinada: boolean;
    nomeRecurso: string;
    profissionais: { id: number; nome: string }[];
    recursos: Recurso[];
    servicos: ServicoAgenda[];
}

/** Formulário de novo agendamento aberto pela agenda (botão, "+" ou horário vago). */
export function NovoAgendamentoModal({ nova, usaRecursos, tipoEntidade, combinada, nomeRecurso, profissionais, recursos, servicos }: Props) {
    const { abertura, form, setForm } = nova;
    if (!abertura) return null;

    return (
        <Modal show maxWidth="sm" onClose={nova.fechar}>
            <div className="p-6">
                <CabecalhoModal
                    titulo={usaRecursos ? 'Nova reserva' : 'Novo agendamento'}
                    rotuloFechar="Fechar novo agendamento"
                    onFechar={nova.fechar}
                    pequeno
                />
                <p className="mb-4 text-sm text-(--text-3)">
                    {new Date(abertura.data + 'T12:00:00').toLocaleDateString('pt-BR', {
                        weekday: 'long', day: '2-digit', month: 'long',
                    })} às {abertura.hora}
                </p>

                <div className="space-y-3">
                    {tipoEntidade === 'profissional' && (
                        <div>
                            <label className="label mb-1" htmlFor="novo-agendamento-profissional">Profissional</label>
                            <select
                                id="novo-agendamento-profissional"
                                value={nova.profissionalId}
                                onChange={e => nova.mudarProfissional(Number(e.target.value))}
                                className="input"
                            >
                                {profissionais.map(p => <option key={p.id} value={p.id}>{p.nome}</option>)}
                            </select>
                        </div>
                    )}

                    {nova.servicosDisponiveis.length > 0 ? (
                        <div>
                            <label className="label mb-1" htmlFor="novo-agendamento-servico">Serviço</label>
                            <select
                                id="novo-agendamento-servico"
                                value={form.servicoId}
                                onChange={e => nova.mudarServico(Number(e.target.value))}
                                className="input"
                            >
                                {nova.servicosDisponiveis.map(servico => (
                                    <option key={servico.id} value={servico.id}>
                                        {servico.nome} — {descricaoServico(servico, nova.profissionalId)}
                                    </option>
                                ))}
                            </select>
                            <ServicosCombo
                                idPrefix="novo-agendamento"
                                principalId={form.servicoId || null}
                                extras={form.extras}
                                onChange={nova.mudarExtras}
                                opcoes={nova.servicosDisponiveis}
                                todos={servicos}
                                profissionalId={nova.profissionalId}
                            />
                            <p className="mt-1 text-xs text-(--text-3)">O término é calculado pela duração dos serviços.</p>
                        </div>
                    ) : (
                        <div className="rounded-xl border border-(--border) bg-(--bg-surface-2) px-3 py-2.5 text-xs text-(--text-3)">
                            Nenhum serviço disponível para este profissional. A reserva será criada sem serviço, com 30 minutos.
                        </div>
                    )}

                    {combinada && servicos.find(s => s.id === form.servicoId)?.requer_recurso && (
                        <div>
                            <label className="label mb-1" htmlFor="novo-agendamento-recurso">{nomeRecurso}</label>
                            <select
                                id="novo-agendamento-recurso"
                                value={nova.recursoId}
                                onChange={e => nova.setRecursoId(Number(e.target.value))}
                                className="input"
                            >
                                {recursos.map(r => <option key={r.id} value={r.id}>{r.nome}</option>)}
                            </select>
                        </div>
                    )}

                    <CampoCliente nova={nova} />

                    <div>
                        <label className="label mb-1" htmlFor="novo-agendamento-telefone">Telefone</label>
                        <input
                            id="novo-agendamento-telefone"
                            value={form.tel}
                            onChange={event => {
                                const tel = normalizePhone(event.target.value);
                                setForm(f => ({ ...f, tel }));
                                nova.pesquisarCliente(tel);
                            }}
                            className="input"
                            inputMode="tel"
                            autoComplete="tel"
                            maxLength={13}
                            aria-invalid={Boolean(form.tel) && !nova.telefoneValido}
                            placeholder="54999999999"
                        />
                        {form.tel && !nova.telefoneValido && (
                            <p className="mt-1 text-xs text-(--danger-text)">Informe o telefone com DDD, por exemplo: 54999999999.</p>
                        )}
                    </div>

                    <div>
                        <label className="label mb-1" htmlFor="novo-agendamento-fim">Horário de término</label>
                        <input
                            id="novo-agendamento-fim"
                            type="time"
                            value={form.fim}
                            onChange={e => setForm(f => ({ ...f, fim: e.target.value }))}
                            className="input"
                        />
                    </div>

                    <RepeticaoCampos
                        repetir={form.repetir}
                        repeticoes={form.repeticoes}
                        onChange={(repetir, repeticoes) => setForm(f => ({ ...f, repetir, repeticoes }))}
                    />

                    <div>
                        <label className="label mb-1" htmlFor="novo-agendamento-observacoes">Observações</label>
                        <textarea
                            id="novo-agendamento-observacoes"
                            value={form.obs}
                            onChange={e => setForm(f => ({ ...f, obs: e.target.value }))}
                            rows={2}
                            className="input"
                        />
                    </div>
                </div>

                {nova.erro && <MensagemErro className="mt-3">{nova.erro}</MensagemErro>}

                <div className="mt-4 flex gap-2">
                    <button onClick={nova.fechar} className="btn-secondary flex-1 justify-center">Cancelar</button>
                    <button onClick={nova.salvar} disabled={!nova.podeSalvar} className="btn-primary flex-1 justify-center">
                        {nova.salvando ? 'Salvando…' : 'Confirmar'}
                    </button>
                </div>
            </div>
        </Modal>
    );
}

/** Nome do cliente com busca: ao escolher um cliente, preenche nome e telefone. */
function CampoCliente({ nova }: { nova: NovoAgendamento }) {
    return (
        <div className="relative">
            <label className="label mb-1" htmlFor="novo-agendamento-cliente">Cliente</label>
            <div className="relative">
                <input
                    id="novo-agendamento-cliente"
                    autoFocus
                    value={nova.form.nome}
                    onChange={event => {
                        const nome = event.target.value;
                        nova.setForm(f => ({ ...f, nome }));
                        nova.pesquisarCliente(nome);
                    }}
                    className="input pr-9"
                    placeholder="Digite o nome para buscar"
                    autoComplete="off"
                />
                {nova.buscandoCliente && (
                    <svg className="absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 animate-spin text-(--text-3)" viewBox="0 0 24 24" fill="none" aria-label="Buscando cliente">
                        <circle cx="12" cy="12" r="9" stroke="currentColor" strokeWidth="3" opacity=".25" />
                        <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" strokeWidth="3" strokeLinecap="round" />
                    </svg>
                )}
            </div>

            {nova.clientesEncontrados.length > 0 && (
                <div className="glass-pop absolute z-20 mt-1 max-h-52 w-full overflow-y-auto rounded-xl border border-(--border-strong) p-1 shadow-2xl">
                    {nova.clientesEncontrados.map(cliente => (
                        <button
                            key={cliente.id}
                            type="button"
                            onClick={() => nova.selecionarCliente(cliente)}
                            className="flex w-full items-center justify-between gap-3 rounded-lg px-3 py-2.5 text-left transition-colors hover:bg-(--bg-surface-2)"
                        >
                            <span className="min-w-0">
                                <span className="block truncate text-sm font-medium text-primary">{cliente.nome}</span>
                                <span className="block text-xs text-(--text-3)">{cliente.telefone}</span>
                            </span>
                            <span className="shrink-0 text-[10px] text-(--text-3)">{cliente.agendamentos_count} ag.</span>
                        </button>
                    ))}
                </div>
            )}

            {nova.clienteSelecionadoId && (
                <p className="mt-1 text-xs text-(--jade)">
                    Cliente existente selecionado. Nome e telefone foram preenchidos automaticamente.
                </p>
            )}
        </div>
    );
}
