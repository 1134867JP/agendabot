import Modal from '@/Components/Modal';
import { CabecalhoModal, MensagemErro } from './ModalPartes';
import { EntidadeAgenda } from './tipos';
import { Bloqueio } from './useBloqueio';
import { fmtHora } from './utils';

/** Formulário "Bloquear horário" (indisponibilidade de alguém ou de um espaço). */
export function NovoBloqueioModal({ bloqueio, entidades, tipoEntidade }: {
    bloqueio: Bloqueio;
    entidades: EntidadeAgenda[];
    tipoEntidade: 'profissional' | 'recurso';
}) {
    const { novo, form, setForm } = bloqueio;
    if (!novo) return null;

    return (
        <Modal show maxWidth="sm" onClose={bloqueio.fechar}>
            <div className="p-6">
                <CabecalhoModal
                    rotulo="Indisponibilidade"
                    titulo="Bloquear horário"
                    rotuloFechar="Fechar bloqueio de horário"
                    onFechar={bloqueio.fechar}
                />
                <div className="space-y-3">
                    <p className="rounded-xl bg-(--bg-surface-2) px-3 py-2 text-sm text-(--text-2)">
                        {new Date(novo.data + 'T12:00:00').toLocaleDateString('pt-BR', { weekday: 'long', day: '2-digit', month: 'long' })}
                    </p>
                    <div>
                        <label className="label mb-1" htmlFor="bloqueio-entidade">{tipoEntidade === 'recurso' ? 'Recurso' : 'Profissional'}</label>
                        <select
                            id="bloqueio-entidade"
                            value={bloqueio.entidadeEscolhida}
                            onChange={e => bloqueio.setEntidadeEscolhida(Number(e.target.value))}
                            className="input"
                        >
                            {entidades.map(entidade => <option key={`${entidade.tipo}-${entidade.id}`} value={entidade.id}>{entidade.nome}</option>)}
                        </select>
                    </div>
                    <div className="grid grid-cols-2 gap-3">
                        <div>
                            <label className="label mb-1" htmlFor="bloqueio-inicio">Início</label>
                            <input id="bloqueio-inicio" type="time" value={novo.hora} onChange={e => bloqueio.mudarInicio(e.target.value)} className="input" />
                        </div>
                        <div>
                            <label className="label mb-1" htmlFor="bloqueio-fim">Término</label>
                            <input id="bloqueio-fim" type="time" value={form.fim} onChange={e => setForm(f => ({ ...f, fim: e.target.value }))} className="input" />
                        </div>
                    </div>
                    <div>
                        <label className="label mb-1" htmlFor="bloqueio-motivo">Motivo</label>
                        <input
                            id="bloqueio-motivo"
                            value={form.motivo}
                            onChange={e => setForm(f => ({ ...f, motivo: e.target.value }))}
                            maxLength={120}
                            className="input"
                            placeholder="Ex.: almoço, reunião ou folga"
                        />
                    </div>
                </div>
                {bloqueio.erro && <MensagemErro className="mt-3">{bloqueio.erro}</MensagemErro>}
                <div className="mt-5 flex gap-2">
                    <button onClick={bloqueio.fechar} className="btn-secondary flex-1 justify-center">Cancelar</button>
                    <button onClick={bloqueio.salvar} disabled={bloqueio.salvando || !bloqueio.entidadeEscolhida} className="btn-primary flex-1 justify-center">
                        {bloqueio.salvando ? 'Salvando…' : 'Bloquear'}
                    </button>
                </div>
            </div>
        </Modal>
    );
}

/** Detalhe de um bloqueio já criado, com a opção de liberar o horário. */
export function DetalheBloqueioModal({ bloqueio }: { bloqueio: Bloqueio }) {
    const { detalhe } = bloqueio;
    if (!detalhe) return null;

    return (
        <Modal show maxWidth="sm" onClose={bloqueio.fecharDetalhe}>
            <div className="p-6">
                <CabecalhoModal
                    rotulo="Horário bloqueado"
                    titulo={detalhe.title}
                    rotuloFechar="Fechar detalhes do bloqueio"
                    onFechar={bloqueio.fecharDetalhe}
                />
                <div className="rounded-xl bg-(--bg-surface-2) px-4 py-3 text-sm text-(--text-2)">
                    <p>{new Date(detalhe.start).toLocaleDateString('pt-BR', { weekday: 'long', day: '2-digit', month: 'long', timeZone: 'America/Sao_Paulo' })}</p>
                    <p className="mt-1 font-medium">{fmtHora(detalhe.start)} – {fmtHora(detalhe.end)}</p>
                    {detalhe.profissional_nome && <p className="mt-1 text-xs text-(--text-3)">{detalhe.profissional_nome}</p>}
                </div>
                <div className="mt-5 flex gap-2">
                    <button onClick={bloqueio.fecharDetalhe} className="btn-secondary flex-1 justify-center">Fechar</button>
                    <button
                        onClick={() => bloqueio.remover(detalhe.id)}
                        className="flex-1 justify-center rounded-lg bg-[rgba(239,68,68,0.12)] px-4 py-2 text-sm font-medium text-(--danger-text)"
                    >
                        Remover bloqueio
                    </button>
                </div>
            </div>
        </Modal>
    );
}
