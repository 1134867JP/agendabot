import { Link } from '@inertiajs/react';
import { useEffect, useState } from 'react';

/** Some quando faltar isso (px) para o fim da página: lá já tem a chamada final e o rodapé. */
const ESCONDER_PERTO_DO_FIM = 700;

/**
 * Botão de cadastro preso no rodapé da tela, só no celular. Aparece depois
 * que o botão do topo sai da tela e some perto do fim, onde a página já tem
 * a própria chamada. Respeita a "barrinha" do iPhone (safe-area).
 */
export default function BarraCtaCelular({ href, texto }: { href: string; texto: string }) {
    const [visivel, setVisivel] = useState(false);

    useEffect(() => {
        const aoRolar = () => {
            const passouDoTopo = window.scrollY > window.innerHeight * 0.7;
            const faltaPouco = document.documentElement.scrollHeight - (window.scrollY + window.innerHeight) < ESCONDER_PERTO_DO_FIM;
            setVisivel(passouDoTopo && !faltaPouco);
        };
        aoRolar();
        window.addEventListener('scroll', aoRolar, { passive: true });
        window.addEventListener('resize', aoRolar);
        return () => {
            window.removeEventListener('scroll', aoRolar);
            window.removeEventListener('resize', aoRolar);
        };
    }, []);

    return (
        <div
            className={`fixed inset-x-0 bottom-0 z-40 border-t border-site-borda bg-site-fundo-vidro px-4 pt-3 backdrop-blur-md transition-transform duration-300 md:hidden ${
                visivel ? 'translate-y-0' : 'pointer-events-none translate-y-full'
            }`}
            style={{ paddingBottom: 'calc(0.75rem + env(safe-area-inset-bottom))' }}
            aria-hidden={!visivel}
        >
            <Link
                href={href}
                tabIndex={visivel ? 0 : -1}
                className="flex min-h-12 w-full items-center justify-center rounded-xl bg-site-verde text-[15px] font-semibold text-site-tinta"
            >
                {texto}
            </Link>
        </div>
    );
}
