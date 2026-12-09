import { usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { PageProps } from '@/types';
import { desligarPush, estadoPush, EstadoPush, ligarPush } from '@/lib/push';

/**
 * Liga/desliga as notificações push neste aparelho. Aparece só quando o
 * servidor tem chaves VAPID e o navegador suporta push.
 */
export default function AvisosNoAparelho({ compacto = false }: { compacto?: boolean }) {
    const chave = usePage<PageProps<{ pushPublicKey?: string | null }>>().props.pushPublicKey ?? null;
    const [estado, setEstado] = useState<EstadoPush | null>(null);
    const [ocupado, setOcupado] = useState(false);
    const [erro, setErro] = useState(false);

    useEffect(() => {
        let vivo = true;
        estadoPush().then(e => vivo && setEstado(e)).catch(() => vivo && setEstado('indisponivel'));
        return () => { vivo = false; };
    }, []);

    if (!chave || estado === null || estado === 'indisponivel' || estado === 'iphone-instalar') return null;

    const alternar = async () => {
        setOcupado(true);
        setErro(false);
        try {
            setEstado(estado === 'ligado' ? await desligarPush() : await ligarPush(chave));
        } catch {
            setErro(true);
        } finally {
            setOcupado(false);
        }
    };

    const texto = estado === 'bloqueado'
        ? 'Avisos bloqueados no navegador. Libere nas configurações do site.'
        : estado === 'ligado'
            ? 'Avisos ligados neste aparelho'
            : 'Receber avisos neste aparelho';

    return (
        <div className={compacto ? 'px-3 py-2' : 'rounded-xl p-3'} style={compacto ? undefined : { border: '1px solid var(--border)' }}>
            <div className="flex items-center justify-between gap-3">
                <div className="min-w-0">
                    <p className="text-xs font-medium" style={{ color: 'var(--text-1)' }}>{texto}</p>
                    {!compacto && estado !== 'bloqueado' && (
                        <p className="text-xs" style={{ color: 'var(--text-3)' }}>
                            Agendamento novo, cancelado ou remarcado e cliente pedindo atendente, mesmo com o painel fechado.
                        </p>
                    )}
                    {erro && <p className="text-xs" style={{ color: 'var(--danger-text)' }}>Não foi possível alterar agora. Tente de novo.</p>}
                </div>
                {estado !== 'bloqueado' && (
                    <button
                        type="button"
                        role="switch"
                        aria-checked={estado === 'ligado'}
                        aria-label="Avisos neste aparelho"
                        onClick={alternar}
                        disabled={ocupado}
                        className="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition-colors disabled:opacity-60"
                        style={{ background: estado === 'ligado' ? 'var(--accent)' : 'var(--bg-surface-2)', border: '1px solid var(--border-strong)' }}
                    >
                        <span
                            className="inline-block h-4 w-4 rounded-full bg-white shadow transition-transform"
                            style={{ transform: estado === 'ligado' ? 'translateX(22px)' : 'translateX(3px)' }}
                        />
                    </button>
                )}
            </div>
        </div>
    );
}
