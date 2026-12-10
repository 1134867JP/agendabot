import { Link } from '@inertiajs/react';
import { MARCA } from '@/conteudo/landing/geral';

/** Nome da marca, levando para a página inicial. */
export default function Logo({ className = 'text-xl text-site-texto' }: { className?: string }) {
    return (
        <Link href={route('home')} className={`font-titulo inline-flex min-h-11 shrink-0 items-center italic ${className}`}>
            {MARCA}
        </Link>
    );
}
