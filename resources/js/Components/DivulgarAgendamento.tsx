import { useState } from 'react';

interface Props {
    url: string;
    nomeNegocio: string;
}

/**
 * Atalhos para o dono espalhar o link de agendamento: compartilhar (WhatsApp ou
 * menu do celular), copiar o link e copiar uma mensagem pronta. Compacto: é um
 * lembrete útil, não a ação principal da tela.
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
        <section aria-labelledby="divulgar-titulo">
            <h2 id="divulgar-titulo" className="font-titulo text-lg text-primary">Seu link de agendamento</h2>
            <p className="mt-0.5 text-[13px] leading-relaxed" style={{ color: 'var(--text-3)' }}>
                Coloque na bio do Instagram, no Google e no Status. Quem abre o link marca sozinho, e o lembrete sai pelo WhatsApp.
            </p>
            <p className="mt-3 truncate rounded-lg px-3 py-2.5 text-[13px]" style={{ background: 'var(--bg-surface)', border: '1px solid var(--border)', color: 'var(--text-1)' }}>
                {url.replace(/^https?:\/\//, '')}
            </p>
            <div className="mt-3 flex flex-wrap items-center gap-x-5 gap-y-2">
                <button type="button" onClick={compartilhar} className="btn-primary min-h-11 px-5">
                    Enviar pelo WhatsApp
                </button>
                <button type="button" onClick={() => copiar(url, 'link')} className="text-sm font-medium underline-offset-4 hover:underline" style={{ color: 'var(--accent)' }}>
                    {copiado === 'link' ? 'Link copiado' : 'Copiar link'}
                </button>
                <button type="button" onClick={() => copiar(mensagem, 'mensagem')} className="text-sm font-medium underline-offset-4 hover:underline" style={{ color: 'var(--accent)' }}>
                    {copiado === 'mensagem' ? 'Mensagem copiada' : 'Copiar mensagem pronta'}
                </button>
            </div>
        </section>
    );
}
