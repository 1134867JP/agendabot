import { Link } from '@inertiajs/react';
import { MARCA, RODAPE, hrefDe } from '@/conteudo/landing/geral';
import Logo from './Logo';

/** Rodapé do site. Links em conteudo/landing/geral.ts (RODAPE). */
export default function Rodape() {
    return (
        <footer className="border-t border-site-borda px-5 py-10 sm:px-6 sm:py-8">
            <div className="mx-auto flex max-w-6xl flex-col items-center gap-5 text-center md:flex-row md:justify-between md:text-left">
                <Logo className="text-lg text-site-texto-2" />

                <nav aria-label="Rodapé">
                    <ul className="flex flex-wrap justify-center gap-x-6 gap-y-1 text-[13px] text-site-texto-3">
                        {RODAPE.map(link => (
                            <li key={link.rotulo}>
                                <Link href={hrefDe(link)} className="inline-flex min-h-11 items-center transition-colors hover:text-site-verde">
                                    {link.rotulo}
                                </Link>
                            </li>
                        ))}
                    </ul>
                </nav>

                <p className="text-xs text-site-texto-3">© {new Date().getFullYear()} {MARCA}</p>
            </div>
        </footer>
    );
}
