import { useEffect, useRef, useState } from 'react';

type FlashTone = 'success' | 'error';

interface Props {
    message: string;
    tone: FlashTone;
    duration?: number;
}

const SAIDA_MS = 200;

export default function FlashMessage({ message, tone, duration = 6000 }: Props) {
    const [visible, setVisible] = useState(true);
    const [saindo, setSaindo] = useState(false);
    const [arrasto, setArrasto] = useState(0);
    const inicioY = useRef<number | null>(null);

    // A barra fina embaixo mostra o tempo restante; o aviso sai quando ela acaba
    // (onAnimationEnd). Passar o mouse ou focar pausa a barra e, com ela, o fechamento.
    // Com "menos movimento" ligado a barra não anima, então um timer garante a saída.
    useEffect(() => {
        setVisible(true);
        setSaindo(false);
        if (!window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) return;
        const timeout = window.setTimeout(() => setVisible(false), duration);
        return () => window.clearTimeout(timeout);
    }, [message, duration]);

    const fechar = () => {
        if (window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) {
            setVisible(false);
            return;
        }
        setSaindo(true);
        window.setTimeout(() => setVisible(false), SAIDA_MS);
    };

    if (!visible) return null;

    const success = tone === 'success';
    const cor = success ? 'var(--jade)' : 'var(--danger-text)';

    // Como as notificações do celular: empurrar para cima dispensa o aviso.
    const tocar = (e: React.TouchEvent) => { inicioY.current = e.touches[0].clientY; };
    const mover = (e: React.TouchEvent) => {
        if (inicioY.current === null) return;
        setArrasto(Math.min(0, e.touches[0].clientY - inicioY.current));
    };
    const soltar = () => {
        inicioY.current = null;
        if (arrasto < -30) fechar();
        else setArrasto(0);
    };

    return (
        <div
            data-saindo={saindo || undefined}
            className="flash-msg glass-pop pointer-events-auto relative flex w-full max-w-md items-start gap-2.5 overflow-hidden rounded-2xl py-2.5 pl-4 pr-1.5 text-sm shadow-xl sm:items-center"
            style={{
                border: `1px solid color-mix(in srgb, ${cor} 40%, var(--border-strong))`,
                color: 'var(--text-1)',
                transform: arrasto ? `translateY(${arrasto}px)` : undefined,
                opacity: arrasto ? Math.max(0.3, 1 + arrasto / 120) : undefined,
                transition: inicioY.current === null ? 'transform 180ms ease, opacity 180ms ease' : 'none',
            }}
            role={success ? 'status' : 'alert'}
            aria-live={success ? 'polite' : 'assertive'}
            onTouchStart={tocar}
            onTouchMove={mover}
            onTouchEnd={soltar}
        >
            {success ? (
                <svg width={14} height={14} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round" className="mt-0.5 shrink-0 sm:mt-0" style={{ color: cor }} aria-hidden>
                    <polyline points="20 6 9 17 4 12" />
                </svg>
            ) : (
                <svg width={14} height={14} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round" className="mt-0.5 shrink-0 sm:mt-0" style={{ color: cor }} aria-hidden>
                    <circle cx="12" cy="12" r="10" />
                    <line x1="12" y1="8" x2="12" y2="12" />
                    <line x1="12" y1="16" x2="12.01" y2="16" />
                </svg>
            )}

            <span className="min-w-0 flex-1 py-0.5 leading-snug">{message}</span>

            <button
                type="button"
                onClick={fechar}
                className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl transition-colors hover:bg-(--bg-surface-2)" style={{ color: 'var(--text-3)' }}
                aria-label="Fechar aviso"
            >
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" aria-hidden>
                    <path d="M6 6l12 12M18 6L6 18" />
                </svg>
            </button>

            <span
                aria-hidden
                className="flash-msg__tempo absolute inset-x-0 bottom-0 h-0.5 opacity-60"
                style={{ animationDuration: `${duration}ms`, background: cor }}
                onAnimationEnd={fechar}
            />
        </div>
    );
}
