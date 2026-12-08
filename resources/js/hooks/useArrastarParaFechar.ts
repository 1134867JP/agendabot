import { useEffect, useRef } from 'react';

/**
 * Janela que sobe de baixo (no celular) fecha quando a pessoa arrasta para
 * baixo, como nos apps. Só começa a arrastar com o conteúdo rolado até o
 * topo, para não brigar com a rolagem da própria janela.
 *
 * Recebe o elemento (de um callback ref guardado em estado), para ligar
 * os gestos assim que a janela aparece na tela.
 */
export function useArrastarParaFechar(el: HTMLElement | null, onFechar: () => void, ativo = true) {
    const fecharRef = useRef(onFechar);
    fecharRef.current = onFechar;

    useEffect(() => {
        if (!el || !ativo || !window.matchMedia('(max-width: 639px) and (pointer: coarse)').matches) return;

        let inicioY = 0;
        let inicioX = 0;
        let inicioT = 0;
        let delta = 0;
        let estado: 'parado' | 'talvez' | 'arrastando' = 'parado';

        const soltar = (animar: boolean) => {
            el.style.transition = animar ? 'transform 220ms cubic-bezier(0.2, 0.8, 0.2, 1)' : '';
            el.style.transform = '';
            const limpar = () => { el.style.transition = ''; };
            if (animar) setTimeout(limpar, 240);
        };

        const comecar = (e: TouchEvent) => {
            const alvo = e.target as HTMLElement | null;
            // Campos, controles deslizantes e listas que rolam de lado ficam com o toque.
            if (e.touches.length !== 1 || alvo?.closest('input, textarea, select, [contenteditable="true"], [data-sem-arrastar]')) {
                estado = 'parado';
                return;
            }
            if (el.scrollTop > 0) {
                estado = 'parado';
                return;
            }
            inicioY = e.touches[0].clientY;
            inicioX = e.touches[0].clientX;
            inicioT = performance.now();
            delta = 0;
            estado = 'talvez';
        };

        const mover = (e: TouchEvent) => {
            if (estado === 'parado') return;
            const dy = e.touches[0].clientY - inicioY;
            const dx = e.touches[0].clientX - inicioX;
            if (estado === 'talvez') {
                if (Math.abs(dy) < 6 && Math.abs(dx) < 6) return;
                // Para cima ou para o lado: é rolagem normal.
                if (dy <= 0 || Math.abs(dx) > Math.abs(dy) || el.scrollTop > 0) {
                    estado = 'parado';
                    return;
                }
                estado = 'arrastando';
                el.style.transition = 'none';
            }
            e.preventDefault();
            delta = Math.max(0, dy);
            el.style.transform = `translateY(${delta}px)`;
        };

        const terminar = () => {
            if (estado !== 'arrastando') {
                estado = 'parado';
                return;
            }
            estado = 'parado';
            const velocidade = delta / Math.max(1, performance.now() - inicioT);
            if (delta > Math.min(140, el.offsetHeight * 0.3) || (delta > 40 && velocidade > 0.6)) {
                el.style.transition = 'transform 180ms ease-in';
                el.style.transform = `translateY(${el.offsetHeight}px)`;
                setTimeout(() => {
                    fecharRef.current();
                    // Se quem abriu decidir manter a janela, ela volta ao lugar.
                    setTimeout(() => soltar(false), 400);
                }, 170);
            } else {
                soltar(true);
            }
        };

        el.addEventListener('touchstart', comecar, { passive: true });
        el.addEventListener('touchmove', mover, { passive: false });
        el.addEventListener('touchend', terminar);
        el.addEventListener('touchcancel', terminar);
        return () => {
            el.removeEventListener('touchstart', comecar);
            el.removeEventListener('touchmove', mover);
            el.removeEventListener('touchend', terminar);
            el.removeEventListener('touchcancel', terminar);
            el.style.transform = '';
            el.style.transition = '';
        };
    }, [el, ativo]);
}
