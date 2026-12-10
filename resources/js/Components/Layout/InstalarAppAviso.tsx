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
    let quando = 0;
    try {
        quando = Number(localStorage.getItem(CHAVE) ?? 0);
    } catch {
        // navegação privada sem localStorage: mostra
    }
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
 * Convite para instalar o Agendabot como app (ícone na tela inicial).
 * Fica só na tela Hoje, numa linha compacta. Some quando já está instalado,
 * quando a pessoa dispensa (volta depois de 14 dias) e em navegadores que não
 * instalam.
 *
 * `mostrarNoIphone={false}`: no iPhone o cartão de notificações da tela Hoje
 * já ensina o mesmo caminho, então este não aparece para não repetir.
 */
export default function InstalarAppAviso({ mostrarNoIphone = true }: { mostrarNoIphone?: boolean }) {
    const [modo, setModo] = useState<'direto' | 'iphone' | null>(null);

    useEffect(() => {
        const avaliar = () => {
            if (rodandoComoApp() || dispensadoRecentemente()) return setModo(null);
            if (podeInstalarDireto()) return setModo('direto');
            if (ehIphoneOuIpad() && mostrarNoIphone) return setModo('iphone');
            setModo(null);
        };
        avaliar();
        return aoMudarInstalacao(avaliar);
    }, [mostrarNoIphone]);

    if (!modo) return null;

    const dispensar = () => {
        try {
            localStorage.setItem(CHAVE, String(Date.now()));
        } catch {
            // navegação privada: só esconde agora
        }
        setModo(null);
    };

    const instalar = async () => {
        const aceitou = await pedirInstalacao();
        if (!aceitou) dispensar();
    };

    return (
        <section aria-label="Instalar o app" className="card flex items-center gap-3 p-3 sm:p-4">
            <img src="/icone-192.png" alt="" className="h-9 w-9 shrink-0 rounded-lg" />
            <div className="min-w-0 flex-1">
                <p className="text-sm font-semibold text-primary">Use como app</p>
                <p className="text-[13px] leading-snug" style={{ color: 'var(--text-2)' }}>
                    {modo === 'direto'
                        ? 'Abre direto pelo ícone.'
                        : <>Toque em <IconeCompartilhar /> Compartilhar e depois em “Adicionar à Tela de Início”.</>}
                </p>
            </div>
            {modo === 'direto' && (
                <button type="button" onClick={instalar} className="btn-primary min-h-10 shrink-0 px-4 text-sm">
                    Instalar
                </button>
            )}
            <button
                type="button"
                onClick={dispensar}
                aria-label="Agora não"
                className="-mr-1 flex h-10 w-10 shrink-0 items-center justify-center rounded-lg transition-colors hover:bg-(--bg-surface-2)"
                style={{ color: 'var(--text-3)' }}
            >
                <svg aria-hidden width={16} height={16} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2} strokeLinecap="round">
                    <path d="M18 6 6 18M6 6l12 12" />
                </svg>
            </button>
        </section>
    );
}
