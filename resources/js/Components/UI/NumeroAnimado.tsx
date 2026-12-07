import { useEffect, useRef, useState } from 'react';

interface Props {
    valor: number;
    /** Formata o número exibido (moeda, porcentagem...). Padrão: inteiro pt-BR. */
    formatar?: (n: number) => string;
    duracaoMs?: number;
}

const inteiro = (n: number) => Math.round(n).toLocaleString('pt-BR');

function prefereMenosMovimento() {
    return typeof window !== 'undefined' && !!window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
}

/**
 * Número que "conta" até o valor ao aparecer e ao mudar (ease-out).
 * O valor final fica sempre no DOM para leitores de tela (sr-only) e,
 * com "menos movimento" ligado, o valor aparece direto.
 */
export default function NumeroAnimado({ valor, formatar = inteiro, duracaoMs = 700 }: Props) {
    const [exibido, setExibido] = useState(() => (prefereMenosMovimento() ? valor : 0));
    const atual = useRef(exibido);

    useEffect(() => {
        if (prefereMenosMovimento() || !Number.isFinite(valor)) {
            atual.current = valor;
            setExibido(valor);
            return;
        }

        const de = atual.current;
        const inicio = performance.now();
        let quadro = 0;

        const passo = (agora: number) => {
            const t = Math.min(1, (agora - inicio) / duracaoMs);
            const suave = 1 - Math.pow(1 - t, 3);
            const n = de + (valor - de) * suave;
            atual.current = n;
            setExibido(n);
            if (t < 1) quadro = requestAnimationFrame(passo);
        };

        quadro = requestAnimationFrame(passo);
        return () => cancelAnimationFrame(quadro);
    }, [valor, duracaoMs]);

    return (
        <span className="tabular-nums">
            <span className="sr-only">{formatar(valor)}</span>
            <span aria-hidden>{formatar(exibido)}</span>
        </span>
    );
}
