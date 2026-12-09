import { useEffect, useState } from 'react';
import { usePage } from '@inertiajs/react';
import { PageProps } from '@/types';
import { desligarPush, EstadoPush, estadoPush, ligarPush, testarPush } from '@/lib/push';

const CHAVE_DISPENSADO = 'agendabot:push-dispensado';
const ESPERA_DIAS = 21;

function dispensadoRecentemente(): boolean {
    let quando = 0;
    try {
        quando = Number(localStorage.getItem(CHAVE_DISPENSADO) ?? 0);
    } catch {
        return false;
    }
    return Date.now() - quando < ESPERA_DIAS * 24 * 60 * 60 * 1000;
}

function IconeSino() {
    return (
        <svg aria-hidden width={20} height={20} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2} strokeLinecap="round" strokeLinejoin="round">
            <path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9" />
            <path d="M10.3 21a1.94 1.94 0 0 0 3.4 0" />
        </svg>
    );
}

function IconeCompartilhar() {
    return (
        <svg aria-hidden width={14} height={14} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2} strokeLinecap="round" strokeLinejoin="round" className="inline-block align-[-2px]">
            <path d="M12 3v12" />
            <path d="m7 8 5-5 5 5" />
            <path d="M5 12v7a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-7" />
        </svg>
    );
}

const TEXTO: Record<EstadoPush, string> = {
    indisponivel: 'Este navegador não recebe notificações. No celular, use o Chrome (Android) ou o app na tela inicial (iPhone).',
    'iphone-instalar': 'No iPhone, os avisos só chegam com o Agendabot na tela inicial (iOS 16.4 ou mais novo).',
    bloqueado: 'As notificações estão bloqueadas neste navegador. Libere nas configurações do site e volte aqui.',
    desligado: 'Receba um aviso neste aparelho quando alguém marcar, cancelar ou remarcar um horário.',
    ligado: 'Este aparelho recebe os agendamentos novos, cancelamentos e remarcações.',
};

/**
 * Liga e desliga os avisos de agendamento neste aparelho.
 * `cartao`: chamada no painel inicial, some quando já está ligado ou é dispensada.
 * `secao`: bloco completo no Perfil, com teste e desligar.
 */
export default function NotificacoesCelular({ variante }: { variante: 'cartao' | 'secao' }) {
    const pushPublicKey = usePage<PageProps<{ pushPublicKey?: string | null }>>().props.pushPublicKey ?? null;
    const [estado, setEstado] = useState<EstadoPush | null>(null);
    const [ocupado, setOcupado] = useState(false);
    const [aviso, setAviso] = useState<{ tom: 'ok' | 'erro'; texto: string } | null>(null);
    const [dispensado, setDispensado] = useState(() => variante === 'cartao' && dispensadoRecentemente());
    // Ativado agora pelo cartão: ele fica na tela para mostrar o resultado do teste.
    const [ativouAgora, setAtivouAgora] = useState(false);

    useEffect(() => {
        if (!pushPublicKey) return;
        let vivo = true;
        estadoPush().then(e => vivo && setEstado(e)).catch(() => vivo && setEstado('indisponivel'));
        return () => { vivo = false; };
    }, [pushPublicKey]);

    if (!pushPublicKey || !estado) return null;

    if (variante === 'cartao') {
        if (dispensado || !(ativouAgora || ['desligado', 'iphone-instalar'].includes(estado))) return null;
    }

    const executar = async (acao: () => Promise<void>) => {
        setOcupado(true);
        setAviso(null);
        try {
            await acao();
        } catch {
            setAviso({ tom: 'erro', texto: 'Não deu certo agora. Tente de novo em instantes.' });
        } finally {
            setOcupado(false);
        }
    };

    const ativar = () => executar(async () => {
        const novo = await ligarPush(pushPublicKey);
        setEstado(novo);
        if (novo === 'ligado') {
            setAtivouAgora(true);
            const erro = await testarPush();
            setAviso(erro
                ? { tom: 'erro', texto: erro }
                : { tom: 'ok', texto: 'Pronto. Mandamos um aviso de teste para este aparelho.' });
        }
    });

    const desativar = () => executar(async () => {
        setEstado(await desligarPush());
        setAviso({ tom: 'ok', texto: 'Este aparelho não recebe mais os avisos.' });
    });

    const testar = () => executar(async () => {
        const erro = await testarPush();
        if (erro) setEstado(await estadoPush());
        setAviso(erro ? { tom: 'erro', texto: erro } : { tom: 'ok', texto: 'Aviso de teste enviado. Deve chegar em alguns segundos.' });
    });

    const dispensar = () => {
        try {
            localStorage.setItem(CHAVE_DISPENSADO, String(Date.now()));
        } catch {
            // navegação privada: só esconde agora
        }
        setDispensado(true);
    };

    const textoIphone = (
        <>Toque em <IconeCompartilhar /> Compartilhar, depois em “Adicionar à Tela de Início”, e abra o Agendabot pelo ícone para ativar.</>
    );

    const botoes = (
        <div className="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2">
            {estado === 'desligado' && (
                <button type="button" onClick={ativar} disabled={ocupado} className="btn-primary min-h-11 px-5">
                    {ocupado ? 'Ativando…' : 'Ativar notificações'}
                </button>
            )}
            {estado === 'ligado' && (
                <>
                    <button type="button" onClick={testar} disabled={ocupado} className="btn-secondary min-h-11 px-5">
                        Enviar teste
                    </button>
                    <button type="button" onClick={desativar} disabled={ocupado} className="text-sm font-medium underline-offset-4 hover:underline" style={{ color: 'var(--text-2)' }}>
                        Desativar neste aparelho
                    </button>
                </>
            )}
            {variante === 'cartao' && (
                <button type="button" onClick={dispensar} className="text-sm font-medium underline-offset-4 hover:underline" style={{ color: 'var(--text-3)' }}>
                    {estado === 'ligado' ? 'Fechar' : 'Agora não'}
                </button>
            )}
        </div>
    );

    const retorno = aviso && (
        <p role="status" className="mt-2 text-[13px]" style={{ color: aviso.tom === 'ok' ? 'var(--tone-green-fg)' : 'var(--danger-text)' }}>
            {aviso.texto}
        </p>
    );

    if (variante === 'cartao') {
        return (
            <section aria-label="Notificações no celular" className="card flex gap-3 p-4 sm:p-5">
                <span className="mt-0.5 shrink-0" style={{ color: 'var(--accent)' }}><IconeSino /></span>
                <div className="min-w-0 flex-1">
                    <p className="text-[15px] font-semibold text-primary">Avisos de agendamento no celular</p>
                    <p className="mt-0.5 text-[13px] leading-snug" style={{ color: 'var(--text-2)' }}>
                        {estado === 'iphone-instalar' ? textoIphone : TEXTO[estado]}
                    </p>
                    {botoes}
                    {retorno}
                </div>
            </section>
        );
    }

    return (
        <section>
            <div className="my-8" style={{ borderTop: '1px solid var(--border)' }} />
            <div className="mb-3">
                <h2 className="text-base font-semibold" style={{ color: 'var(--text-1)' }}>Notificações no celular</h2>
                <p className="mt-0.5 text-xs" style={{ color: 'var(--text-3)' }}>Vale para este aparelho. Ative em cada celular ou computador que você usa.</p>
            </div>
            <p className="text-sm leading-snug" style={{ color: 'var(--text-2)' }}>{TEXTO[estado]}</p>
            {estado === 'iphone-instalar' && (
                <p className="mt-2 text-sm leading-snug" style={{ color: 'var(--text-2)' }}>{textoIphone}</p>
            )}
            {botoes}
            {retorno}
        </section>
    );
}
