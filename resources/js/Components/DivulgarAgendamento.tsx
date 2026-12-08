import { useState } from 'react';

interface Props {
    url: string;
    nomeNegocio: string;
}

/**
 * Atalhos para o dono espalhar o link de agendamento: copiar, mandar pelo
 * WhatsApp e uma mensagem pronta para Status, Instagram ou lista de clientes.
 */
export default function DivulgarAgendamento({ url, nomeNegocio }: Props) {
    const [copiado, setCopiado] = useState<'link' | 'mensagem' | null>(null);
    const mensagem = `Agora dá para marcar seu horário na ${nomeNegocio} a qualquer hora, sem esperar resposta: ${url}`;

    const copiar = async (texto: string, qual: 'link' | 'mensagem') => {
        try {
            await navigator.clipboard.writeText(texto);
            setCopiado(qual);
            window.setTimeout(() => setCopiado(null), 2500);
        } catch {
            setCopiado(null);
        }
    };

    const compartilhar = async () => {
        if (typeof navigator.share === 'function') {
            try {
                await navigator.share({ title: nomeNegocio, text: mensagem });
                return;
            } catch {
                // Cancelado pelo usuário ou indisponível: cai no WhatsApp.
            }
        }
        window.open(`https://wa.me/?text=${encodeURIComponent(mensagem)}`, '_blank', 'noopener,noreferrer');
    };

    return (
        <section className="card p-4 sm:p-5" aria-labelledby="divulgar-titulo">
            <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div className="min-w-0">
                    <p id="divulgar-titulo" className="text-sm font-semibold text-primary">Divulgue seu link de agendamento</p>
                    <p className="mt-0.5 text-xs" style={{ color: 'var(--text-3)' }}>
                        Coloque na bio do Instagram, no Google e no Status. Quem clicar marca sozinho, e o lembrete sai pelo WhatsApp.
                    </p>
                    <p className="mt-2 truncate font-mono text-xs" style={{ color: 'var(--text-2)' }}>{url}</p>
                </div>
            </div>
            <div className="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-3">
                <button type="button" onClick={compartilhar} className="btn-primary min-h-11 justify-center" style={{ background: '#25D366' }}>
                    Enviar pelo WhatsApp
                </button>
                <button type="button" onClick={() => copiar(url, 'link')} className="btn-secondary min-h-11 justify-center">
                    {copiado === 'link' ? 'Link copiado' : 'Copiar link'}
                </button>
                <button type="button" onClick={() => copiar(mensagem, 'mensagem')} className="btn-secondary min-h-11 justify-center">
                    {copiado === 'mensagem' ? 'Mensagem copiada' : 'Copiar mensagem pronta'}
                </button>
            </div>
        </section>
    );
}
