import { usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { PageProps, SubscriptionInfo } from '@/types';
import Sidebar from '@/Components/Layout/Sidebar';
import SubscriptionBanner from '@/Components/Layout/SubscriptionBanner';
import InstalarAppAviso from '@/Components/Layout/InstalarAppAviso';
import { useNotificacoes } from '@/hooks/useNotificacoes';
import NotificacoesBell from '@/Components/NotificacoesBell';
import BottomNavigation from '@/Components/Layout/BottomNavigation';
import PageHeader from '@/Components/UI/PageHeader';
import { definirNomeDaAba } from '@/lib/tituloAba';
import FlashMessage from '@/Components/UI/FlashMessage';

function useAppHeight() {
    useEffect(() => {
        const set = () => {
            const viewport = window.visualViewport;
            const height = viewport?.height ?? window.innerHeight;
            // offsetTop representa somente o deslocamento da área visível (ex.: teclado).
            // pageTop também inclui o scroll do documento e fazia telas full-height
            // acompanharem o gesto novamente no Safari, dando sensação de scroll invertido.
            const top = viewport?.offsetTop ?? 0;
            document.documentElement.style.setProperty('--app-height', `${height}px`);
            document.documentElement.style.setProperty('--app-top', `${top}px`);
        };

        set();
        window.visualViewport?.addEventListener('resize', set);
        window.visualViewport?.addEventListener('scroll', set);

        return () => {
            window.visualViewport?.removeEventListener('resize', set);
            window.visualViewport?.removeEventListener('scroll', set);
        };
    }, []);
}

interface Props {
    children: React.ReactNode;
    title?: string;
    subtitle?: string;
    headerActions?: React.ReactNode;
    fullHeight?: boolean;
    /**
     * Tela cheia no celular (ex.: conversa aberta): esconde o cabeçalho, o aviso
     * do plano e a navegação inferior, porque a própria tela tem topo e campo de
     * mensagem embaixo, como num app de mensagens.
     */
    immersiveMobile?: boolean;
}

const MenuIcon = () => (
    <svg width={20} height={20} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" aria-hidden>
        <path d="M4 6h16M4 12h16M4 18h16" />
    </svg>
);

export default function AppLayout({ children, title, subtitle, headerActions, fullHeight, immersiveMobile = false }: Props) {
    useAppHeight();

    const page = usePage<PageProps<{
        currentTenant?: { id: number; nome: string; slug: string; modo_bot?: 'agendamento' | 'triagem' | null } | null;
        flash?: { success?: string; erro?: string };
        subscription?: SubscriptionInfo | null;
    }>>();

    const { currentTenant, flash, subscription } = page.props;
    // Antes dos efeitos do <Head> da página: a aba mostra o nome do estabelecimento.
    definirNomeDaAba(currentTenant?.nome);
    const [sidebarOpen, setSidebarOpen] = useState(false);
    const mostrarBottomNav = !!currentTenant && !immersiveMobile;
    const conversasGerenciamAtualizacao = page.url.startsWith('/painel/conversas');
    const {
        conversasNaoLidas,
        conversasPreview,
        semConfirmacao,
        novaMensagem,
        resetarNovaMensagem,
    } = useNotificacoes(!!currentTenant && !conversasGerenciamAtualizacao);

    return (
        <div
            className={fullHeight ? 'flex w-full max-w-full overflow-hidden' : 'min-h-dvh w-full max-w-full lg:flex lg:h-dvh lg:overflow-hidden'}
            style={fullHeight ? {
                position: 'fixed',
                top: 'var(--app-top, 0px)',
                left: 0,
                right: 0,
                height: 'var(--app-height, 100dvh)',
                overscrollBehavior: 'none',
                color: 'var(--text-1)',
            } : {
                color: 'var(--text-1)',
            }}
        >
            <a href="#main-content" className="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-100 focus:rounded-lg focus:px-4 focus:py-2 focus:text-sm focus:font-medium focus:text-white" style={{ background: 'var(--accent)' }}>Pular para o conteúdo</a>
            <Sidebar open={sidebarOpen} onClose={() => setSidebarOpen(false)} conversasNaoLidas={conversasNaoLidas} novaMensagem={novaMensagem} resetarNovaMensagem={resetarNovaMensagem} />
            <div className={`flex min-w-0 flex-1 flex-col ${fullHeight ? 'overflow-hidden' : 'lg:overflow-hidden'}`}>
                <header className={`glass-bar sticky top-0 z-10 h-14 shrink-0 items-center gap-2 px-3 sm:gap-3 sm:px-4 lg:hidden ${immersiveMobile ? 'hidden' : 'flex'}`} style={{ borderBottom: '1px solid var(--glass-border)' }}>
                    <button onClick={() => setSidebarOpen(true)} className="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg transition-colors hover:bg-(--bg-surface-2)" style={{ color: 'var(--text-2)' }} aria-label="Abrir menu"><MenuIcon /></button>
                    <span className="min-w-0 flex-1 truncate text-base text-primary font-titulo">{currentTenant?.nome ?? 'Painel'}</span>
                    {currentTenant && <div className="ml-auto"><NotificacoesBell count={conversasNaoLidas} preview={conversasPreview} semConfirmacao={semConfirmacao} size="md" align="right" /></div>}
                </header>
                {subscription && !immersiveMobile && <SubscriptionBanner subscription={subscription} />}
                {currentTenant && !immersiveMobile && <InstalarAppAviso />}
                {/* Avisos flutuam por cima da tela, como num app: não empurram o conteúdo. */}
                {(flash?.success || flash?.erro) && (
                    <div className="pointer-events-none fixed inset-x-0 top-[calc(env(safe-area-inset-top)+0.5rem)] z-[70] flex flex-col items-center gap-2 px-3 lg:left-auto lg:right-5 lg:top-5 lg:w-[26rem] lg:px-0">
                        {flash?.success && <FlashMessage key={`success-${flash.success}`} message={flash.success} tone="success" />}
                        {flash?.erro && <FlashMessage key={`error-${flash.erro}`} message={flash.erro} tone="error" duration={8000} />}
                    </div>
                )}
                <main id="main-content" {...(fullHeight ? {} : { 'scroll-region': '' })} className={fullHeight ? `flex min-h-0 min-w-0 max-w-full flex-1 flex-col overflow-hidden ${mostrarBottomNav ? 'app-full-height-with-bottom-nav' : ''}` : `relative min-w-0 max-w-full p-4 sm:p-6 lg:min-h-0 lg:flex-1 lg:overflow-y-auto ${mostrarBottomNav ? 'app-content-with-bottom-nav' : ''}`}>
                    {/* key: trocar de tela remonta o invólucro e a entrada roda de novo (ver motion.css). */}
                    <div key={page.component} className="anim-page contents">
                        {!fullHeight && title && <PageHeader title={title} subtitle={subtitle} actions={headerActions} />}
                        {children}
                    </div>
                </main>
            </div>
            {mostrarBottomNav && !sidebarOpen && <BottomNavigation conversasNaoLidas={conversasNaoLidas} />}
        </div>
    );
}
