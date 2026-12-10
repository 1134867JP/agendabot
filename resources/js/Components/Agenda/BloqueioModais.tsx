import Modal from '@/Components/Modal';
import { AgendamentoCalendario, EntidadeAgenda } from '@/Components/Agenda/tipos';
import { fmtHora } from '@/Components/Agenda/utils';

export interface BloqueioModalState {
    data: string;
    hora: string;
}

export interface BloqueioForm {
    fim: string;
    motivo: string;
}

interface DetalheProps {
    bloqueio: AgendamentoCalendario;
    onFechar: () => void;
    onRemover: (id: number) => void;
}

/** Detalhe de um horário bloqueado, com a opção de remover o bloqueio. */
export function DetalheBloqueioModal({ bloqueio, onFechar, onRemover }: DetalheProps) {
    return (
        <Modal show maxWidth="sm" onClose={onFechar}>
        <Modal show maxWidth="sm" onClose={() => onFechar()}>
            <div className="p-6">
                <div className="mb-4 flex items-start justify-between">
                    <div>
                        <p className="label mb-1">Horário bloqueado</p>
                        <h3 className="text-xl font-semibold text-primary font-titulo">
                            {bloqueio.title}
                        </h3>
                    </div>
                    <button type="button" onClick={() => onFechar()} aria-label="Fechar detalhes do bloqueio" className="flex h-10 w-10 items-center justify-center rounded-full hover:bg-(--bg-surface-2)" style={{ color: 'var(--text-3)' }}>
                        <svg width={14} height={14} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5"><path d="M18 6L6 18M6 6l12 12" /></svg>
                    </button>
                </div>
                <div className="rounded-xl px-4 py-3 text-sm" style={{ background: 'var(--bg-surface-2)', color: 'var(--text-2)' }}>
                    <p>{new Date(bloqueio.start).toLocaleDateString('pt-BR', { weekday: 'long', day: '2-digit', month: 'long', timeZone: 'America/Sao_Paulo' })}</p>
                    <p className="mt-1 font-medium">{fmtHora(bloqueio.start)} – {fmtHora(bloqueio.end)}</p>
                    {bloqueio.profissional_nome && <p className="mt-1 text-xs" style={{ color: 'var(--text-3)' }}>{bloqueio.profissional_nome}</p>}
                </div>
                <div className="mt-5 flex gap-2">
                    <button onClick={() => onFechar()} className="btn-secondary flex-1 justify-center">Fechar</button>
                    <button onClick={() => onRemover(bloqueio.id)} className="flex-1 justify-center rounded-lg px-4 py-2 text-sm font-medium" style={{ background: 'rgba(239,68,68,0.12)', color: 'var(--danger-text)' }}>
                        Remover bloqueio
                    </button>
                </div>
            </div>
        </Modal>
        </Modal>
    );
}

interface NovoProps {
    modal: BloqueioModalState;
    form: BloqueioForm;
    entidades: EntidadeAgenda[];
    entidadeId: number;
    tipoEntidade: 'recurso' | 'profissional';
    erro: string | null;
    salvando: boolean;
    onMudarHora: (hora: string) => void;
    onMudarForm: (parcial: Partial<BloqueioForm>) => void;
    onMudarEntidade: (id: number) => void;
    onFechar: () => void;
    onCriar: () => void;
}

/** Formulário para bloquear um intervalo de uma agenda (almoço, reunião, folga). */
export function NovoBloqueioModal({ modal, form, entidades, entidadeId, tipoEntidade, erro, salvando, onMudarHora, onMudarForm, onMudarEntidade, onFechar, onCriar }: NovoProps) {
    return (
        <Modal show maxWidth="sm" onClose={onFechar}>
        <Modal show maxWidth="sm" onClose={() => onFechar()}>
            <div>
                <div className="p-6">
                    <div className="mb-4 flex items-start justify-between">
                        <div>
                            <p className="label mb-1">Indisponibilidade</p>
                            <h3 className="text-xl font-semibold text-primary font-titulo">Bloquear horário</h3>
                        </div>
                        <button type="button" onClick={() => onFechar()} aria-label="Fechar bloqueio de horário" className="flex h-10 w-10 items-center justify-center rounded-full hover:bg-(--bg-surface-2)" style={{ color: 'var(--text-3)' }}>
                            <svg width={14} height={14} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5"><path d="M18 6L6 18M6 6l12 12" /></svg>
                        </button>
                    </div>
                    <div className="space-y-3">
                        <p className="rounded-xl px-3 py-2 text-sm" style={{ background: 'var(--bg-surface-2)', color: 'var(--text-2)' }}>
                            {new Date(modal.data + 'T12:00:00').toLocaleDateString('pt-BR', { weekday: 'long', day: '2-digit', month: 'long' })}
                        </p>
                        <div>
                            <label className="label mb-1" htmlFor="bloqueio-entidade">{tipoEntidade === 'recurso' ? 'Recurso' : 'Profissional'}</label>
                            <select id="bloqueio-entidade" value={entidadeId} onChange={e => onMudarEntidade(Number(e.target.value))} className="input">
                                {entidades.map(entidade => <option key={`${entidade.tipo}-${entidade.id}`} value={entidade.id}>{entidade.nome}</option>)}
                            </select>
                        </div>
                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <label className="label mb-1" htmlFor="bloqueio-inicio">Início</label>
                                <input
                                    id="bloqueio-inicio"
                                    type="time"
                                    value={modal.hora}
                                    onChange={e => onMudarHora(e.target.value)}
                                    className="input"
                                />
                            </div>
                            <div>
                                <label className="label mb-1" htmlFor="bloqueio-fim">Término</label>
                                <input id="bloqueio-fim" type="time" value={form.fim} onChange={e => onMudarForm({ fim: e.target.value })} className="input" />
                            </div>
                        </div>
                        <div>
                            <label className="label mb-1" htmlFor="bloqueio-motivo">Motivo</label>
                            <input id="bloqueio-motivo" value={form.motivo} onChange={e => onMudarForm({ motivo: e.target.value })} maxLength={120} className="input" placeholder="Ex.: almoço, reunião ou folga" />
                        </div>
                    </div>
                    {erro && <p className="mt-3 rounded-lg px-3 py-2 text-sm" style={{ background: 'rgba(239,68,68,0.1)', color: 'var(--danger-text)' }}>{erro}</p>}
                    <div className="mt-5 flex gap-2">
                        <button onClick={() => onFechar()} className="btn-secondary flex-1 justify-center">Cancelar</button>
                        <button onClick={onCriar} disabled={salvando || !entidadeId} className="btn-primary flex-1 justify-center">{salvando ? 'Salvando…' : 'Bloquear'}</button>
                    </div>
                </div>
            </div>
        </Modal>
        </Modal>
    );
}
