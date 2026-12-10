import { useEffect, useState } from 'react';
import {
    aoMudarInstalacao,
    ehIphoneOuIpad,
    pedirInstalacao,
    podeInstalarDireto,
    rodandoComoApp,
} from '@/lib/instalarApp';

const CHAVE = 'agendabot:instalar-app-dispensado';
const ESPERA_DIAS = 14;

function dispensadoRecentemente(): boolean {
    const quando = Number(localStorage.getItem(CHAVE) ?? 0);
    return Date.now() - quando < ESPERA_DIAS * 24 * 60 * 60 * 1000;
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

/**
 * Faixa discreta no topo do painel convidando a pôr o Agendabot na tela
 * inicial. Some quando já está instalado, quando a pessoa dispensa (volta
 * depois de 14 dias) e em navegadores que não instalam.
 */
export default function InstalarAppAviso() {
    const [modo, setModo] = useState<'direto' | 'iphone' | null>(null);

    useEffect(() => {
        const avaliar = () => {
            if (rodandoComoApp() || dispensadoRecentemente()) return setModo(null);
            if (podeInstalarDireto()) return setModo('direto');
            if (ehIphoneOuIpad()) return setModo('iphone');
            setModo(null);
        };
        avaliar();
        return aoMudarInstalacao(avaliar);
    }, []);

    if (!modo) return null;

    const dispensar = () => {
        localStorage.setItem(CHAVE, String(Date.now()));
        setModo(null);
    };

    const instalar = async () => {
        const aceitou = await pedirInstalacao();
        if (!aceitou) dispensar();
    };

    return (
        <div
            role="region"
            aria-label="Instalar o app"
            className="mx-3 mt-3 flex items-center gap-3 rounded-2xl border py-2.5 pl-3 pr-1.5 sm:mx-6"
            style={{ background: 'var(--bg-surface)', borderColor: 'var(--border)' }}
        >
            <img src="/icone-192.png" alt="" className="h-11 w-11 shrink-0 rounded-[12px]" />
            <div className="min-w-0 flex-1">
                <p className="text-sm font-semibold" style={{ color: 'var(--text-1)' }}>
                    Ponha o Agendabot na tela inicial
                </p>
                {modo === 'direto' ? (
                    <p className="text-xs leading-snug" style={{ color: 'var(--text-2)' }}>
                        Abre direto pelo ícone, em tela cheia, como um app.
                    </p>
                ) : (
                    <p className="text-xs leading-snug" style={{ color: 'var(--text-2)' }}>
                        Toque em <IconeCompartilhar /> Compartilhar e depois em “Adicionar à Tela de Início”.
                    </p>
                )}
            </div>
            {modo === 'direto' && (
                <button type="button" onClick={instalar} className="btn-primary shrink-0 px-3 py-1.5 text-sm">
                    Instalar
                </button>
            )}
            <button
                type="button"
                onClick={dispensar}
                aria-label="Agora não"
                className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full transition-colors hover:bg-(--bg-surface-2)"
                style={{ color: 'var(--text-3)' }}
            >
                <svg aria-hidden width={16} height={16} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2} strokeLinecap="round">
                    <path d="M18 6 6 18M6 6l12 12" />
                </svg>
            </button>
        </div>
    );
}
