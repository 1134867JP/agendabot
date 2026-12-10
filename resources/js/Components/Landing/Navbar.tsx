import { Link } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { CHAMADA_CADASTRO, LINK_ENTRAR, LinkSite, MENU, hrefDe } from '@/conteudo/landing/geral';
import Icone from './Icone';
import Logo from './Logo';

/** Link do menu: <a> para âncoras (#secao), Link do Inertia para páginas. */
function ItemMenu({ link, ativo, className, aoClicar }: { link: LinkSite; ativo: boolean; className: string; aoClicar?: () => void }) {
    const props = {
        href: hrefDe(link),
        className,
        onClick: aoClicar,
        'aria-current': ativo ? ('page' as const) : undefined,
    };
    return link.ancora ? <a {...props}>{link.rotulo}</a> : <Link {...props}>{link.rotulo}</Link>;
}

/**
 * Menu fixo no topo.
 * - Celular: marca, botão "Começar grátis" e ☰, que abre a lista de links.
 * - A partir de 768px (md): links em linha, sem ☰.
 * Os links vêm de conteudo/landing/geral.ts.
 */
export default function Navbar({ paginaAtual }: { paginaAtual?: string }) {
    const [rolou, setRolou] = useState(false);
    const [aberto, setAberto] = useState(false);

    useEffect(() => {
        const aoRolar = () => setRolou(window.scrollY > 20);
        aoRolar();
        window.addEventListener('scroll', aoRolar, { passive: true });
        return () => window.removeEventListener('scroll', aoRolar);
    }, []);

    // Fecha com Esc e quando a tela passa a ter o menu em linha.
    useEffect(() => {
        if (!aberto) return;
        const aoTeclar = (e: KeyboardEvent) => e.key === 'Escape' && setAberto(false);
        const aoRedimensionar = () => window.innerWidth >= 768 && setAberto(false);
        window.addEventListener('keydown', aoTeclar);
        window.addEventListener('resize', aoRedimensionar);
        return () => {
            window.removeEventListener('keydown', aoTeclar);
            window.removeEventListener('resize', aoRedimensionar);
        };
    }, [aberto]);

    const fechar = () => setAberto(false);
    const ativo = (link: LinkSite) => !link.ancora && link.rota === paginaAtual;
    const comFundo = rolou || aberto;

    return (
        <>
            {/* Fundo escuro atrás do menu aberto. Fica FORA do <header>: o desfoque
                (backdrop-blur) do header prenderia um `fixed` dentro dele. */}
            {aberto && <div className="fixed inset-0 z-40 bg-black/50 md:hidden" onClick={fechar} aria-hidden="true" />}
            <header
                className={`fixed inset-x-0 top-0 z-50 transition-colors duration-300 ${
                    comFundo ? 'border-b border-site-verde/15 bg-site-fundo-vidro backdrop-blur-md' : 'border-b border-transparent'
                }`}
            >
                <div className="mx-auto flex max-w-6xl items-center justify-between gap-3 px-4 py-2 sm:px-6 sm:py-3">
                    <Logo />

                    {/* Tela grande: links em linha */}
                    <nav aria-label="Principal" className="hidden items-center gap-7 md:flex">
                        {MENU.map(link => (
                            <ItemMenu
                                key={link.rotulo}
                                link={link}
                                ativo={ativo(link)}
                                className="inline-flex min-h-11 items-center text-sm text-site-texto-3 transition-colors hover:text-site-texto aria-[current=page]:text-site-texto"
                            />
                        ))}
                        <span className="h-4 w-px bg-site-borda-forte" aria-hidden="true" />
                        <ItemMenu
                            link={LINK_ENTRAR}
                            ativo={false}
                            className="inline-flex min-h-11 items-center text-sm font-medium text-site-texto-2 transition-colors hover:text-site-texto"
                        />
                    </nav>

                    <div className="flex items-center gap-1.5">
                        <Link
                            href={route(CHAMADA_CADASTRO.rota)}
                            className="inline-flex min-h-11 items-center rounded-lg bg-site-verde px-3.5 text-[13px] font-semibold text-site-tinta transition-all hover:brightness-110 sm:px-4"
                        >
                            {CHAMADA_CADASTRO.curta}
                        </Link>

                        {/* Celular: botão ☰ */}
                        <button
                            type="button"
                            onClick={() => setAberto(a => !a)}
                            aria-expanded={aberto}
                            aria-controls="menu-celular"
                            aria-label={aberto ? 'Fechar menu' : 'Abrir menu'}
                            className="grid h-11 w-11 place-items-center rounded-lg text-site-texto-2 transition-colors hover:bg-site-superficie-2 hover:text-site-texto md:hidden"
                        >
                            <Icone nome={aberto ? 'fechar' : 'menu'} tamanho={22} />
                        </button>
                    </div>
                </div>

                {/* Celular: lista aberta pelo ☰ */}
                {aberto && (
                    <nav
                        id="menu-celular"
                        aria-label="Principal"
                        className="site-entra border-t border-site-borda px-4 pb-5 pt-2 md:hidden"
                    >
                        <ul className="flex flex-col">
                            {[...MENU, LINK_ENTRAR].map(link => (
                                <li key={link.rotulo} className="border-b border-site-borda last:border-0">
                                    <ItemMenu
                                        link={link}
                                        ativo={ativo(link)}
                                        aoClicar={fechar}
                                        className="flex min-h-13 items-center justify-between text-base font-medium text-site-texto-2 aria-[current=page]:text-site-verde"
                                    />
                                </li>
                            ))}
                        </ul>
                    </nav>
                )}
            </header>
        </>
    );
}
