import { useEffect, useState } from 'react';

/**
 * `true` enquanto a tela bate com a media query e atualiza ao redimensionar.
 * Ex.: `useMidia('(min-width: 1024px)')` para saber se é computador.
 */
export function useMidia(consulta: string): boolean {
    const [bate, setBate] = useState(() => typeof window !== 'undefined' && window.matchMedia(consulta).matches);

    useEffect(() => {
        const mq = window.matchMedia(consulta);
        const atualizar = () => setBate(mq.matches);
        atualizar();
        mq.addEventListener('change', atualizar);
        return () => mq.removeEventListener('change', atualizar);
    }, [consulta]);

    return bate;
}
