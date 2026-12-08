import { PropsWithChildren, useEffect } from 'react';
import { definirNomeDaAba } from '@/lib/tituloAba';
import { EstabelecimentoPublico } from '@/types/publico';

/**
 * Layout da página pública de agendamento: sem menu do painel, tema claro,
 * pensado primeiro para o celular do cliente.
 */
export default function PublicoLayout({ estabelecimento, children }: PropsWithChildren<{ estabelecimento: EstabelecimentoPublico }>) {
    definirNomeDaAba(estabelecimento.nome);

    // Tema claro só aqui. O ThemeProvider aplica o tema salvo do painel depois
    // deste efeito, então a classe é reaplicada sempre que ele trocar.
    useEffect(() => {
        const root = document.documentElement;
        const claro = () => {
            if (!root.classList.contains('light') || root.classList.contains('dark')) {
                root.classList.remove('dark');
                root.classList.add('light');
            }
        };
        claro();
        const observador = new MutationObserver(claro);
        observador.observe(root, { attributes: true, attributeFilter: ['class'] });
        return () => {
            observador.disconnect();
            const salvo = localStorage.getItem('theme') === 'light' ? 'light' : 'dark';
            root.classList.remove('light', 'dark');
            root.classList.add(salvo);
        };
    }, []);

    const local = [estabelecimento.endereco, estabelecimento.cidade].filter(Boolean).join(' · ');

    const inicial = estabelecimento.nome.trim().charAt(0).toUpperCase() || 'A';

    return (
        <div className="min-h-dvh" style={{ color: 'var(--text-1)' }}>
            <header className="px-4 pt-5">
                <div className="mx-auto flex max-w-md items-center gap-4 border-b pb-5" style={{ borderColor: 'var(--border)' }}>
                    <span
                        aria-hidden
                        className="font-titulo grid h-14 w-14 shrink-0 place-items-center rounded-xl text-2xl"
                        style={{ background: 'var(--accent)', color: 'var(--accent-contrast)' }}
                    >
                        {inicial}
                    </span>
                    <div className="min-w-0">
                        <p className="text-xs font-medium" style={{ color: 'var(--accent)' }}>Agendamento online</p>
                        <h1 className="font-titulo text-2xl leading-tight break-words">
                            {estabelecimento.nome}
                        </h1>
                        {local && <p className="mt-0.5 text-sm" style={{ color: 'var(--text-2)' }}>{local}</p>}
                    </div>
                </div>
            </header>

            <main className="mx-auto max-w-md px-4 pt-5 pb-16">{children}</main>

            <footer className="pb-8 text-center text-xs" style={{ color: 'var(--text-3)' }}>
                Agendamento feito com Agendabot
            </footer>
        </div>
    );
}
