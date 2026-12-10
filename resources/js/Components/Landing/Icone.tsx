/**
 * Ícones do site público. Para um ícone novo, adicione o desenho (atributo
 * `d` de um <path> de 24×24, traço, como os do Heroicons outline) em ICONES.
 */
const ICONES = {
    check: 'M20 6 9 17l-5-5',
    seta: 'M5 12h14M13 6l6 6-6 6',
    setaBaixo: 'M12 5v14M5 12l7 7 7-7',
    menu: 'M4 7h16M4 12h16M4 17h16',
    fechar: 'M6 6l12 12M18 6 6 18',
    mais: 'M12 5v14M5 12h14',
    enviar: 'M22 2 11 13M22 2l-7 20-4-9-9-4 20-7z',
    conversa:
        'M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z',
    calendario: 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z',
    pessoas:
        'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z',
} as const;

export type NomeIcone = keyof typeof ICONES;

interface Props {
    nome: NomeIcone;
    tamanho?: number;
    espessura?: number;
    className?: string;
}

export default function Icone({ nome, tamanho = 20, espessura = 2, className }: Props) {
    return (
        <svg
            width={tamanho}
            height={tamanho}
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth={espessura}
            strokeLinecap="round"
            strokeLinejoin="round"
            className={className}
            aria-hidden="true"
        >
            <path d={ICONES[nome]} />
        </svg>
    );
}
