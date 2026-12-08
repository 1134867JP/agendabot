import { Link, usePage } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import { PageProps, TipoServico } from '@/types';
import { buildConfigTabs } from '@/lib/configTabs';

export default function ConfiguracoesTabs() {
    const page = usePage<PageProps<{
        currentTenant?: { tipo_servico: TipoServico; agenda?: { modo?: string; recursos?: string; profissionais?: string } } | null;
        tenantPapel?: string | null;
    }>>();
    const { auth, currentTenant, tenantPapel } = page.props as typeof page.props & { tenantPapel?: string | null };
    const isAdmin = auth.user.is_super_admin || tenantPapel === 'admin';
    const tipo    = currentTenant?.tipo_servico ?? 'personalizado';
    const url     = page.url;

    const tabs = buildConfigTabs(tipo, isAdmin, currentTenant?.agenda);
    const faixaRef = useRef<HTMLDivElement>(null);

    // A aba atual pode estar fora da tela na faixa do celular: traz para o centro.
    useEffect(() => {
        const faixa = faixaRef.current;
        const ativa = faixa?.querySelector<HTMLElement>('[data-ativa]');
        if (!faixa || !ativa) return;
        faixa.scrollLeft = ativa.offsetLeft - (faixa.clientWidth - ativa.offsetWidth) / 2;
    }, [url]);
    // Vale o caminho mais específico: /painel/configuracoes/assistente acende
    // "Assistente", não "Meu negócio".
    const caminho = url.split(/[?#]/)[0];
    const ativa = tabs
        .filter(tab => caminho === tab.path || caminho.startsWith(tab.path + '/'))
        .sort((a, b) => b.path.length - a.path.length)[0]?.path;
    const isActive = (path: string) => path === ativa;

    const mobileLabel = (routeName: string, label: string) => ({
        'tenant.configuracoes.index': 'Negócio',
        'tenant.profissionais.index': 'Atendentes',
        'tenant.opcoes-extras.index': 'Pagamentos',
        'tenant.regras-agendamento.index': 'Regras',
        'tenant.triagem.index': 'Humano',
        'tenant.equipe.index': 'Acessos',
        'tenant.configuracoes.assistente': 'Assistente',
    }[routeName] ?? label);

    return (
        <div className="mb-6 -mt-2">
            {/* Celular: faixa rolável que ocupa uma linha só e mostra a aba atual. */}
            <nav className="-mx-4 sm:hidden" aria-label="Configurações">
                <div ref={faixaRef} className="flex gap-2 overflow-x-auto px-4 pb-1 scroll-hidden">
                    {tabs.map(tab => {
                        const active = isActive(tab.path);
                        return (
                            <Link
                                key={tab.routeName}
                                href={route(tab.routeName)}
                                aria-current={active ? 'page' : undefined}
                                data-ativa={active ? '' : undefined}
                                className="flex shrink-0 items-center gap-1.5 rounded-full border px-3.5 py-2 text-[13px] font-medium transition-colors focus-visible:outline-solid focus-visible:outline-2 focus-visible:outline-(--accent)"
                                style={{
                                    background: active ? 'var(--accent-light)' : 'var(--bg-surface)',
                                    borderColor: active ? 'var(--accent)' : 'var(--border)',
                                    color: active ? 'var(--accent)' : 'var(--text-2)',
                                }}
                            >
                                <svg width={15} height={15} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                                    <path d={tab.icon} />
                                </svg>
                                {mobileLabel(tab.routeName, tab.label)}
                            </Link>
                        );
                    })}
                </div>
            </nav>

            <nav className="hidden overflow-x-auto scroll-hidden sm:block" aria-label="Configurações">
                <div className="flex min-w-max gap-0.5" style={{ borderBottom: '1px solid var(--border)' }}>
                    {tabs.map(tab => {
                        const active = isActive(tab.path);
                        return (
                            <Link
                                key={tab.routeName}
                                href={route(tab.routeName)}
                                preserveScroll
                                aria-current={active ? 'page' : undefined}
                                className={`config-tab${active ? ' config-tab--active' : ''}`}
                            >
                                <svg width={15} height={15} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" aria-hidden>
                                    <path d={tab.icon} />
                                </svg>
                                {tab.label}
                            </Link>
                        );
                    })}
                </div>
            </nav>
        </div>
    );
}
