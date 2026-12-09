import { useForm } from '@inertiajs/react';
import Modal from '@/Components/Modal';
import FormField from '@/Components/UI/FormField';
import { Conversa, Mensagem } from './tipos';
import { formatarTelefone, nomeRealDe } from './utils';

// ─── Modal Nova Conversa ──────────────────────────────────────────────────────

export function NovaConversaModal({ onClose, initialTelefone = '' }: { onClose: () => void; initialTelefone?: string }) {
    const { data, setData, post, processing, errors, reset } = useForm({
        telefone: initialTelefone,
        mensagem: '',
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post(route('tenant.conversas.iniciar'), {
            onSuccess: () => { reset(); onClose(); },
        });
    };

    return (
        <Modal show maxWidth="sm" onClose={onClose}>
            <div className="p-5 sm:p-6">
                <div className="mb-4 flex items-center justify-between">
                    <h3 className="text-lg font-semibold text-primary font-titulo">
                        Nova conversa
                    </h3>
                    <button
                        onClick={onClose}
                        style={{ color: 'var(--text-3)' }}
                        className="hover:text-primary transition-colors text-lg leading-none"
                    >
                        ✕
                    </button>
                </div>

                <form onSubmit={submit} className="space-y-3">
                    <FormField label="Telefone (com DDD e código do país)" htmlFor="nova-conversa-telefone" error={errors.telefone} required>
                        <input
                            id="nova-conversa-telefone"
                            type="tel"
                            value={data.telefone}
                            onChange={e => setData('telefone', e.target.value)}
                            placeholder="Ex: 5549999999999"
                            className="input"
                            autoFocus
                        />
                    </FormField>
                    <FormField label="Mensagem" htmlFor="nova-conversa-mensagem" error={errors.mensagem} required>
                        <textarea
                            id="nova-conversa-mensagem"
                            value={data.mensagem}
                            onChange={e => setData('mensagem', e.target.value)}
                            placeholder="Olá! Tudo bem?"
                            rows={3}
                            className="input resize-none"
                        />
                    </FormField>
                    <div className="flex flex-col-reverse gap-2 pt-1 sm:flex-row sm:justify-end">
                        <button type="button" onClick={onClose} className="btn-secondary">
                            Cancelar
                        </button>
                        <button
                            type="submit"
                            disabled={processing || !data.telefone.trim() || !data.mensagem.trim()}
                            className="btn-primary"
                        >
                            {processing ? 'Enviando…' : 'Enviar'}
                        </button>
                    </div>
                </form>
            </div>
        </Modal>
    );
}

export function RenomearContatoModal({ conversa, onClose, onSaved }: { conversa: Conversa; onClose: () => void; onSaved: (nome: string) => void }) {
    const { data, setData, patch, processing, errors } = useForm({
        nome: nomeRealDe(conversa) ?? '',
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        const nome = data.nome.trim();
        if (!nome) return;

        patch(route('tenant.conversas.cliente.nome', conversa.id), {
            preserveScroll: true,
            onSuccess: () => {
                onSaved(nome);
                onClose();
            },
        });
    };

    return (
        <Modal show maxWidth="sm" onClose={onClose}>
            <div className="p-5 sm:p-6">
                <div className="mb-4 flex items-center justify-between gap-3">
                    <div>
                        <h3 id="renomear-contato-titulo" className="text-lg font-semibold text-primary font-titulo">
                            Nome do contato
                        </h3>
                        <p className="mt-0.5 text-xs" style={{ color: 'var(--text-3)' }}>{formatarTelefone(conversa.telefone_cliente)}</p>
                    </div>
                    <button type="button" onClick={onClose} aria-label="Fechar" className="rounded-lg p-2 transition-colors hover:bg-surface-2" style={{ color: 'var(--text-3)' }}>
                        <svg width={16} height={16} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round"><path d="M18 6 6 18M6 6l12 12"/></svg>
                    </button>
                </div>

                <form onSubmit={submit}>
                    <FormField label="Como sua equipe reconhece esse cliente?" htmlFor="nome-contato" error={errors.nome} required>
                        <input
                            id="nome-contato"
                            value={data.nome}
                            onChange={e => setData('nome', e.target.value)}
                            placeholder="Ex: Mariana Silva"
                            maxLength={120}
                            className="input"
                            autoFocus
                        />
                    </FormField>

                    <div className="mt-4 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                        <button type="button" onClick={onClose} className="btn-secondary">Cancelar</button>
                        <button type="submit" disabled={processing || !data.nome.trim()} className="btn-primary">
                            {processing ? 'Salvando…' : 'Salvar nome'}
                        </button>
                    </div>
                </form>
            </div>
        </Modal>
    );
}
