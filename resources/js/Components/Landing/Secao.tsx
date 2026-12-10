import { ReactNode } from 'react';

/**
 * Bloco de conteúdo do site. Todo espaçamento vertical e lateral das páginas
 * públicas sai daqui, então mexer em PADDING_* muda o ritmo do site inteiro.
 *
 * Mobile first: valores sem prefixo valem para o celular; `sm:` (≥640px) e
 * `lg:` (≥1024px) só aumentam o respiro em telas maiores.
 */
const PADDING_LADOS = 'px-5 sm:px-6';
const PADDING_CIMA = 'pt-16 sm:pt-20 lg:pt-24';
const PADDING_BAIXO = 'pb-16 sm:pb-20 lg:pb-24';

const LARGURAS = {
    estreita: 'max-w-3xl',
    media: 'max-w-5xl',
    larga: 'max-w-6xl',
} as const;

interface SecaoProps {
    children: ReactNode;
    /** Vira âncora: /#como-funciona */
    id?: string;
    largura?: keyof typeof LARGURAS;
    /** Linha fina separando da seção de cima. */
    linhaEmCima?: boolean;
    /** Cola na seção de cima (sem o espaço de cima). */
    semEspacoEmCima?: boolean;
    className?: string;
}

export default function Secao({ children, id, largura = 'media', linhaEmCima = false, semEspacoEmCima = false, className = '' }: SecaoProps) {
    const classes = [
        PADDING_LADOS,
        semEspacoEmCima ? '' : PADDING_CIMA,
        PADDING_BAIXO,
        linhaEmCima ? 'border-t border-site-borda' : '',
        className,
    ].join(' ');

    return (
        <section id={id} className={classes}>
            <div className={`mx-auto ${LARGURAS[largura]}`}>{children}</div>
        </section>
    );
}

interface TituloProps {
    children: ReactNode;
    subtitulo?: ReactNode;
    centralizado?: boolean;
    /** Use 'h1' só no topo da página (uma vez por página). */
    nivel?: 'h1' | 'h2';
    className?: string;
}

/** Título de seção: 30px no celular, 36px a partir do tablet. */
export function TituloSecao({ children, subtitulo, centralizado = false, nivel = 'h2', className = 'mb-10 sm:mb-14' }: TituloProps) {
    const Tag = nivel;

    return (
        <div className={`${centralizado ? 'mx-auto text-center' : ''} max-w-2xl ${className}`}>
            <Tag className="font-titulo text-[30px] leading-[1.1] text-site-texto sm:text-4xl">
                {children}
            </Tag>
            {subtitulo && (
                <p className={`mt-3 text-[15px] leading-relaxed text-site-texto-3 sm:text-base ${centralizado ? 'mx-auto' : ''} max-w-md`}>
                    {subtitulo}
                </p>
            )}
        </div>
    );
}

/** Caixa com fundo e borda suaves, usada em cartões e perguntas. */
export function Cartao({ children, className = '' }: { children: ReactNode; className?: string }) {
    return (
        <div className={`rounded-2xl border border-site-borda bg-site-superficie p-5 sm:p-6 ${className}`}>
            {children}
        </div>
    );
}
