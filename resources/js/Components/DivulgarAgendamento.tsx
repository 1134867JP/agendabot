import { useState } from 'react';

interface Props {
    url: string;
    nomeNegocio: string;
}

const IconeLink = () => (
    <svg width={18} height={18} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden>
        <path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71" />
        <path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71" />
    </svg>
);

/**
 * Atalhos para o dono espalhar o link de agendamento: compartilhar (WhatsApp ou
 * menu do celular), copiar o link e copiar uma mensagem pronta. Compacto: é um
 * lembrete útil, não a ação principal da tela.
 */
export default function DivulgarAgendamento({ url, nomeNegocio }: Props) {
    const [copiado, setCopiado] = useState<'link' | 'mensagem' | null>(null);
    const mensagem = `Agora dá para marcar seu horário na ${nomeNegocio} a qualquer hora, sem esperar resposta: ${url}`;
    const urlVisivel = url.replace(/^https?:\/\//, '');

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
            <div className="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                <div className="flex min-w-0 items-start gap-3">
                    <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl" style={{ background: 'var(--jade-light)', color: 'var(--jade)' }}>
                        <IconeLink />
                    </span>
                    <div className="min-w-0">
                        <p id="divulgar-titulo" className="text-sm font-semibold text-primary">Seu link de agendamento</p>
                        <p className="mt-0.5 text-xs leading-5" style={{ color: 'var(--text-3)' }}>
                            Na bio do Instagram, no Google e no Status: quem clicar marca sozinho.
                        </p>
                        <p className="mt-1 truncate font-mono text-xs" style={{ color: 'var(--text-2)' }} title={url}>{urlVisivel}</p>
                    </div>
                </div>
                <div className="grid shrink-0 grid-cols-3 gap-2 lg:flex">
                    <button type="button" onClick={compartilhar} className="btn-primary min-h-10 justify-center px-3 text-xs">
                        Compartilhar
                    </button>
                    <button type="button" onClick={() => copiar(url, 'link')} className="btn-secondary min-h-10 justify-center px-3 text-xs" aria-live="polite">
                        {copiado === 'link' ? 'Copiado ✓' : 'Copiar link'}
                    </button>
                    <button type="button" onClick={() => copiar(mensagem, 'mensagem')} className="btn-secondary min-h-10 justify-center px-3 text-xs" aria-live="polite">
                        {copiado === 'mensagem' ? 'Copiada ✓' : 'Copiar mensagem'}
                    </button>
                </div>
            </div>
        </section>
    );
}
