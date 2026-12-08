/**
 * Deixa o painel instalável como app (tela inicial do celular).
 *
 * O Chrome/Android dispara `beforeinstallprompt` uma vez, logo que a página
 * carrega, antes de qualquer tela do painel montar. Por isso o evento é
 * guardado aqui e o aviso (InstalarAppAviso) lê daqui quando aparece.
 * No iPhone não existe esse evento: lá o aviso só explica o caminho manual.
 */

interface EventoInstalar extends Event {
    prompt: () => Promise<void>;
    userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>;
}

const MUDOU = 'agendabot:instalar-app';
let pedido: EventoInstalar | null = null;

export function iniciarAppInstalavel(): void {
    if (typeof window === 'undefined') return;

    window.addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault();
        pedido = e as EventoInstalar;
        window.dispatchEvent(new Event(MUDOU));
    });

    window.addEventListener('appinstalled', () => {
        pedido = null;
        window.dispatchEvent(new Event(MUDOU));
    });

    if ('serviceWorker' in navigator && window.isSecureContext) {
        window.addEventListener('load', () => {
            navigator.serviceWorker.register('/sw.js').catch(() => {
                // Sem service worker o painel funciona igual; só não fica instalável.
            });
        });
    }
}

export function podeInstalarDireto(): boolean {
    return pedido !== null;
}

/** Abre a janela de instalação do navegador. Devolve true se a pessoa aceitou. */
export async function pedirInstalacao(): Promise<boolean> {
    if (!pedido) return false;
    const atual = pedido;
    pedido = null;
    await atual.prompt();
    const { outcome } = await atual.userChoice;
    window.dispatchEvent(new Event(MUDOU));
    return outcome === 'accepted';
}

export function aoMudarInstalacao(fn: () => void): () => void {
    window.addEventListener(MUDOU, fn);
    return () => window.removeEventListener(MUDOU, fn);
}

export function rodandoComoApp(): boolean {
    return window.matchMedia('(display-mode: standalone)').matches
        || (navigator as Navigator & { standalone?: boolean }).standalone === true;
}

export function ehIphoneOuIpad(): boolean {
    const ua = navigator.userAgent;
    return /iPhone|iPad|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
}
