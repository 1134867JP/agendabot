import { router } from '@inertiajs/react';

/**
 * "Puxar para atualizar" no app instalado na tela inicial. Instalado, o
 * painel não tem a barra do navegador nem o recarregar do Safari; sem isto
 * a pessoa não teria como buscar os agendamentos novos sem trocar de tela.
 */
const LIMIAR = 70;
const MAXIMO = 110;

function instalado(): boolean {
    return window.matchMedia?.('(display-mode: standalone)').matches
        || (navigator as Navigator & { standalone?: boolean }).standalone === true;
}

/** Algo entre o dedo e a página já está rolado para baixo? Então é rolagem, não puxão. */
function algoRolado(alvo: Element | null): boolean {
    for (let el = alvo; el && el !== document.body; el = el.parentElement) {
        if (el.scrollTop > 0) return true;
    }
    return window.scrollY > 0;
}

export function iniciarPuxarParaAtualizar(): void {
    if (typeof window === 'undefined' || !instalado() || !window.matchMedia('(pointer: coarse)').matches) return;

    const indicador = document.createElement('div');
    indicador.setAttribute('aria-hidden', 'true');
    indicador.className = 'puxar-indicador';
    indicador.innerHTML = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M5 12l7 7 7-7"/></svg>';
    document.body.appendChild(indicador);

    let inicioY = 0;
    let inicioX = 0;
    let puxado = 0;
    let estado: 'parado' | 'talvez' | 'puxando' | 'carregando' = 'parado';

    const mostrar = (distancia: number) => {
        indicador.style.transform = `translate(-50%, ${distancia - 48}px) rotate(${distancia >= LIMIAR ? 180 : 0}deg)`;
        indicador.style.opacity = String(Math.min(1, distancia / LIMIAR));
    };
    const esconder = () => {
        indicador.classList.remove('puxar-carregando');
        indicador.style.transition = 'transform 200ms ease, opacity 200ms ease';
        indicador.style.transform = 'translate(-50%, -48px)';
        indicador.style.opacity = '0';
        setTimeout(() => { indicador.style.transition = ''; }, 220);
    };

    document.addEventListener('touchstart', e => {
        if (estado === 'carregando' || e.touches.length !== 1) return;
        const alvo = e.target as Element | null;
        if (document.querySelector('[role="dialog"], #modal') || alvo?.closest('input, textarea, select, [data-sem-puxar]') || algoRolado(alvo)) {
            estado = 'parado';
            return;
        }
        inicioY = e.touches[0].clientY;
        inicioX = e.touches[0].clientX;
        puxado = 0;
        estado = 'talvez';
    }, { passive: true });

    document.addEventListener('touchmove', e => {
        if (estado !== 'talvez' && estado !== 'puxando') return;
        const dy = e.touches[0].clientY - inicioY;
        const dx = e.touches[0].clientX - inicioX;
        if (estado === 'talvez') {
            if (Math.abs(dy) < 8 && Math.abs(dx) < 8) return;
            if (dy <= 0 || Math.abs(dx) > Math.abs(dy)) {
                estado = 'parado';
                return;
            }
            estado = 'puxando';
            indicador.style.transition = 'none';
        }
        e.preventDefault();
        // Resistência: o indicador anda menos que o dedo, como nos apps.
        puxado = Math.min(MAXIMO, Math.max(0, dy) * 0.5);
        mostrar(puxado);
    }, { passive: false });

    const terminar = () => {
        if (estado !== 'puxando') {
            if (estado === 'talvez') estado = 'parado';
            return;
        }
        if (puxado < LIMIAR) {
            estado = 'parado';
            esconder();
            return;
        }
        estado = 'carregando';
        indicador.style.transition = 'transform 150ms ease';
        indicador.style.transform = `translate(-50%, ${LIMIAR - 44}px)`;
        indicador.classList.add('puxar-carregando');
        router.reload({
            onFinish: () => {
                estado = 'parado';
                esconder();
            },
        });
    };
    document.addEventListener('touchend', terminar);
    document.addEventListener('touchcancel', terminar);
}
