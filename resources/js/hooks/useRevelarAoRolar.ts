import { useEffect } from 'react';

/**
 * Site público: elementos com [data-reveal] entram (fade + subida) quando chegam
 * na tela. A classe js-reveal só é posta quando o IntersectionObserver existe,
 * então sem JavaScript ou num navegador antigo tudo aparece normalmente.
 * O estilo fica em motion.css; "menos movimento" mostra tudo parado.
 */
export function useRevelarAoRolar() {
    useEffect(() => {
        if (typeof IntersectionObserver === 'undefined') return;

        const raiz = document.documentElement;
        raiz.classList.add('js-reveal');

        const observador = new IntersectionObserver(
            entradas => {
                for (const entrada of entradas) {
                    if (!entrada.isIntersecting) continue;
                    entrada.target.classList.add('is-visible');
                    observador.unobserve(entrada.target);
                }
            },
            { rootMargin: '0px 0px -10% 0px', threshold: 0.08 },
        );

        document.querySelectorAll('[data-reveal]').forEach(el => observador.observe(el));

        return () => {
            observador.disconnect();
            raiz.classList.remove('js-reveal');
        };
    }, []);
}
