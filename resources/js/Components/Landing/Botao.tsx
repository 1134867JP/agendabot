import { Link } from '@inertiajs/react';
import { ReactNode } from 'react';

/**
 * Botão-link do site público.
 * - `principal`: verde, para a ação que importa (cadastro).
 * - `secundario`: contorno discreto, para a alternativa.
 *
 * No celular ocupa a largura toda (mais fácil de acertar com o dedo); a
 * partir de 640px volta ao tamanho do texto. Use `larguraTotal={false}`
 * para manter compacto também no celular.
 */
type Variante = 'principal' | 'secundario';
type Tamanho = 'md' | 'lg';

const VARIANTES: Record<Variante, string> = {
    principal: 'bg-site-verde text-site-tinta font-semibold hover:brightness-110',
    secundario: 'border border-site-borda-forte text-site-texto-2 font-medium hover:bg-site-superficie-2 hover:text-site-texto',
};

const TAMANHOS: Record<Tamanho, string> = {
    md: 'min-h-11 px-5 text-sm rounded-xl',
    lg: 'min-h-12 px-7 text-[15px] rounded-xl',
};

interface Props {
    href: string;
    children: ReactNode;
    variante?: Variante;
    tamanho?: Tamanho;
    larguraTotal?: boolean;
    /** Link para uma seção da mesma página (#id): usa <a> em vez do Link do Inertia. */
    ancora?: boolean;
    className?: string;
}

export default function Botao({
    href,
    children,
    variante = 'principal',
    tamanho = 'lg',
    larguraTotal = true,
    ancora = false,
    className = '',
}: Props) {
    const classes = [
        'inline-flex items-center justify-center gap-2 text-center transition-all',
        'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-site-verde',
        VARIANTES[variante],
        TAMANHOS[tamanho],
        larguraTotal ? 'w-full sm:w-auto' : '',
        className,
    ].join(' ');

    return ancora
        ? <a href={href} className={classes}>{children}</a>
        : <Link href={href} className={classes}>{children}</Link>;
}
