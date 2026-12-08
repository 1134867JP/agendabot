import { PropsWithChildren, useEffect } from 'react';
import { definirNomeDaAba } from '@/lib/tituloAba';
import { EstabelecimentoPublico } from '@/types/publico';
import { iniciais } from '@/lib/iniciais';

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
    const mapa = local ? `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(`${estabelecimento.nome} ${local}`)}` : null;
    const hoje = estabelecimento.hoje;
    const corHoje = hoje?.status === 'aberto' ? 'var(--jade)' : hoje?.status === 'abre' ? 'var(--amber-text)' : 'var(--text-3)';

    return (
        <div className="min-h-dvh" style={{ background: 'var(--bg-app)', color: 'var(--text-1)' }}>
            <header
                className="border-b px-4 pt-7 pb-5"
                style={{ background: 'var(--bg-surface)', borderColor: 'var(--border)' }}
            >
                <div className="mx-auto max-w-md">
                    <div className="flex items-start gap-3.5">
                        <span
                            className="flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl text-lg font-bold text-white"
                            style={{ background: 'var(--accent)', boxShadow: '0 6px 16px -6px color-mix(in srgb, var(--accent) 60%, transparent)' }}
                            aria-hidden
                        >
                            {iniciais(estabelecimento.nome)}
                        </span>
                        <div className="min-w-0 flex-1">
                            <h1 className="text-[24px] leading-tight font-semibold break-words" style={{ letterSpacing: '-0.02em' }}>
                                {estabelecimento.nome}
                            </h1>
                            {hoje && (
                                <p className="mt-1 flex items-center gap-1.5 text-sm font-medium" style={{ color: corHoje }}>
                                    <span className="h-2 w-2 rounded-full" style={{ background: corHoje }} aria-hidden />
                                    {hoje.texto}
                                </p>
                            )}
                        </div>
                    </div>

                    {(local || estabelecimento.whatsapp) && (
                        <div className="mt-4 flex flex-wrap gap-2">
                            {mapa && (
                                <a
                                    href={mapa}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="flex min-h-10 min-w-0 max-w-full items-center gap-1.5 rounded-full border px-3.5 text-[13px]"
                                    style={{ borderColor: 'var(--border)', color: 'var(--text-2)' }}
                                >
                                    <svg width={14} height={14} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" className="shrink-0" aria-hidden>
                                        <path d="M21 10c0 7-9 13-9 13S3 17 3 10a9 9 0 0118 0z" /><circle cx="12" cy="10" r="3" />
                                    </svg>
                                    <span className="truncate">{local}</span>
                                </a>
                            )}
                            {estabelecimento.whatsapp && (
                                <a
                                    href={`https://wa.me/${estabelecimento.whatsapp}`}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="flex min-h-10 items-center gap-1.5 rounded-full border px-3.5 text-[13px] font-medium"
                                    style={{ borderColor: 'color-mix(in srgb, var(--jade) 45%, transparent)', color: 'var(--jade)' }}
                                >
                                    <svg width={14} height={14} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden>
                                        <path d="M21 11.5a8.4 8.4 0 01-12.5 7.4L3 21l2.1-5.4A8.5 8.5 0 1121 11.5z" />
                                    </svg>
                                    Tirar dúvida no WhatsApp
                                </a>
                            )}
                        </div>
                    )}
                </div>
            </header>

            <main className="mx-auto max-w-md px-4 pt-5 pb-16">{children}</main>

            <footer className="pb-8 text-center text-xs" style={{ color: 'var(--text-3)' }}>
                Agendamento feito com{' '}
                <a href="/?ref=pagina-publica" className="font-medium underline-offset-2 hover:underline" style={{ color: 'var(--text-2)' }}>
                    Agendabot
                </a>
            </footer>
        </div>
    );
}
