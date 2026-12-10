import { ReactNode } from 'react';

/**
 * Cabeçalho dos modais da agenda: rótulo pequeno opcional, título e o "×".
 * `pequeno`: sem rótulo e colado no texto de baixo (novo agendamento).
 */
export function CabecalhoModal({ titulo, rotulo, rotuloFechar, onFechar, pequeno = false }: {
    titulo: ReactNode;
    rotulo?: string;
    rotuloFechar: string;
    onFechar: () => void;
    pequeno?: boolean;
}) {
    return (
        <div className={`${pequeno ? 'mb-1' : 'mb-4'} flex items-start justify-between`}>
            <div>
                {rotulo && <p className="label mb-1">{rotulo}</p>}
                <h3 className="text-xl font-semibold text-primary font-titulo">{titulo}</h3>
            </div>
            <button
                type="button"
                onClick={onFechar}
                aria-label={rotuloFechar}
                // Área de toque de 40px; no cabeçalho pequeno as margens negativas
                // mantêm o "×" no mesmo lugar sem empurrar o texto.
                className={`flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-(--text-3) transition-colors hover:bg-(--bg-surface-2) ${pequeno ? '-m-1.5' : ''}`}
            >
                <svg width={14} height={14} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round" aria-hidden>
                    <path d="M18 6L6 18M6 6l12 12" />
                </svg>
            </button>
        </div>
    );
}

/** Caixa vermelha de erro dentro dos modais. */
export function MensagemErro({ children, className = '' }: { children: ReactNode; className?: string }) {
    return (
        <p className={`rounded-lg bg-[rgba(239,68,68,0.1)] px-3 py-2 text-sm text-(--danger-text) ${className}`}>
            {children}
        </p>
    );
}
