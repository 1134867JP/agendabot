import { PropsWithChildren, useEffect } from 'react';
import { definirNomeDaAba } from '@/lib/tituloAba';
import { EstabelecimentoPublico } from '@/types/publico';

/**
 * Layout da página pública de agendamento: sem menu do painel, tema claro,
 * pensado primeiro para o celular do cliente.
 */
export default function PublicoLayout({ estabelecimento, children }: PropsWithChildren<{ estabelecimento: EstabelecimentoPublico }>) {
    definirNomeDaAba(estabelecimento.nome);

    useEffect(() => {
        const root = document.documentElement;
        const anterior = root.classList.contains('dark') ? 'dark' : 'light';
        root.classList.remove('dark');
        root.classList.add('light');
        return () => {
            root.classList.remove('light');
            root.classList.add(anterior);
        };
    }, []);

    const local = [estabelecimento.endereco, estabelecimento.cidade].filter(Boolean).join(' · ');

    return (
        <div className="min-h-dvh" style={{ background: 'var(--bg-app)', color: 'var(--text-1)' }}>
            <header
                className="border-b px-4 pt-7 pb-5"
                style={{ background: 'var(--bg-surface)', borderColor: 'var(--border)' }}
            >
                <div className="mx-auto max-w-md">
                    <p className="text-xs font-semibold uppercase tracking-[0.12em]" style={{ color: 'var(--accent)' }}>
                        Agendamento online
                    </p>
                    <h1 className="mt-1 text-[28px] leading-tight font-semibold break-words" style={{ letterSpacing: '-0.02em' }}>
                        {estabelecimento.nome}
                    </h1>
                    {local && <p className="mt-1 text-sm" style={{ color: 'var(--text-2)' }}>{local}</p>}
                </div>
            </header>

            <main className="mx-auto max-w-md px-4 pt-5 pb-16">{children}</main>

            <footer className="pb-8 text-center text-xs" style={{ color: 'var(--text-3)' }}>
                Agendamento feito com Agendabot
            </footer>
        </div>
    );
}
