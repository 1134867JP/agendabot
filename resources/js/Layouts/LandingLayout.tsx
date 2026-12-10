import { ReactNode } from 'react';
import ForceDark from '@/Components/ForceDark';
import Navbar from '@/Components/Landing/Navbar';
import Rodape from '@/Components/Landing/Rodape';
import BarraCtaCelular from '@/Components/Landing/BarraCtaCelular';

interface Props {
    children: ReactNode;
    /** Nome da rota da página, para marcar o item certo no menu. */
    paginaAtual?: 'home' | 'precos';
    /** Botão de cadastro fixo no rodapé da tela do celular. */
    barraCelular?: { href: string; texto: string };
}

/**
 * Casca de todas as páginas públicas: menu no topo, conteúdo e rodapé.
 *
 * Onde mexer:
 * - textos e links do menu/rodapé: conteudo/landing/geral.ts
 * - cores: resources/css/site.css
 * - peças reaproveitáveis (botão, seção, celular...): Components/Landing/
 */
export default function LandingLayout({ children, paginaAtual, barraCelular }: Props) {
    return (
        <ForceDark>
            <div className="site min-h-dvh overflow-x-clip bg-site-fundo text-site-texto">
                <Navbar paginaAtual={paginaAtual} />
                <main>{children}</main>
                <Rodape />
                {barraCelular && <BarraCtaCelular {...barraCelular} />}
            </div>
        </ForceDark>
    );
}
