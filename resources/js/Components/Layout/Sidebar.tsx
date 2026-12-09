import { Link, router, usePage } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import { PageProps, SubscriptionInfo, TipoServico } from '@/types';
import { useTheme } from '@/Components/ThemeProvider';
import ToastNovaMensagem from '@/Components/ToastNovaMensagem';
import { CONFIG_PATHS } from '@/lib/configTabs';
import { TIPOS_COM_PROFISSIONAIS } from '@/lib/tenantNav';

interface NavItem {
    label: string;
    routeName: string;
    path: string;
    icon: string;
    tipos?: TipoServico[];
    adminOnly?: boolean; // só admin do tenant ou superadmin vê
    ocultoEmTriagem?: boolean; // some do menu quando o tenant está no modo triagem (bot não agenda)
    activePaths?: string[]; // caminhos extras que mantêm o item ativo (ex.: hub de config)
    planos?: string[];
    papeis?: string[]; // papéis do tenant que veem o item (superadmin vê sempre)
}

const SECTIONS_TENANT: { label: string; items: NavItem[] }[] = [
    {
        label: 'Trabalho',
        items: [
            { label: 'Hoje', routeName: 'tenant.dashboard', path: '/painel', icon: 'M3 9l9-7 9 7v11a2 2 0 01-2 2H5a2 2 0 01-2-2z M9 22V12h6v10' },
            { label: 'Agenda', routeName: 'tenant.agenda', path: '/painel/agenda', icon: 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z', ocultoEmTriagem: true, activePaths: ['/painel/agenda', '/painel/agendamentos'] },
            { label: 'Conversas', routeName: 'tenant.conversas.index', path: '/painel/conversas', icon: 'M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z' },
        ],
    },
    {
        label: 'Relacionamento',
        items: [
            { label: 'Clientes', routeName: 'tenant.clientes.index', path: '/painel/clientes', icon: 'M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2M23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75M9 7a4 4 0 110 8 4 4 0 010-8z' },
        ],
    },
    {
        label: 'Gestão',
        items: [
            { label: 'Comissões', routeName: 'tenant.comissoes.index', path: '/painel/comissoes', tipos: TIPOS_COM_PROFISSIONAIS, papeis: ['admin', 'profissional'], icon: 'M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z' },
            { label: 'Desempenho', routeName: 'tenant.analytics', path: '/painel/analytics', planos: ['pro', 'business'], adminOnly: true, icon: 'M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 00-2-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z' },
        ],
    },
    {
        label: 'Sistema',
        items: [
            {
                label: 'Configurações',
                routeName: 'tenant.configuracoes.index',
                path: '/painel/configuracoes',
                icon: 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z M15 12a3 3 0 11-6 0 3 3 0 016 0z',
                activePaths: CONFIG_PATHS,
                adminOnly: true,
            },
        ],
    },
];

const SECTIONS_SUPER_ADMIN: { label: string; items: NavItem[] }[] = [
    {
        label: 'Admin',
        items: [
            { label: 'Dashboard', routeName: 'superadmin.dashboard',     path: '/superadmin',         icon: 'M3 9l9-7 9 7v11a2 2 0 01-2 2H5a2 2 0 01-2-2z M9 22V12h6v10' },
            { label: 'Tenants',   routeName: 'superadmin.tenants.index', path: '/superadmin/tenants', icon: 'M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4' },
            { label: 'Financeiro',   routeName: 'superadmin.financeiro',   path: '/superadmin/financeiro',   icon: 'M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z' },
            { label: 'Logs',         routeName: 'superadmin.logs',         path: '/superadmin/logs',         icon: 'M4 6h16M4 10h16M4 14h16M4 18h7' },
            { label: 'Erros do navegador', routeName: 'superadmin.erros-frontend.index', path: '/superadmin/erros-navegador', icon: 'M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z' },
            { label: 'Jobs',         routeName: 'superadmin.jobs',         path: '/superadmin/jobs',         icon: 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z' },
            { label: 'Tokens IA',    routeName: 'superadmin.tokens',       path: '/superadmin/tokens',       icon: 'M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-6h2v6zm0-8h-2V7h2v2z M9 11l3-3 3 3' },
        ],
    },
];

const Icon = ({ d }: { d: string }) => (
    <svg width={15} height={15} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" aria-hidden>
        <path d={d} />
    </svg>
);

interface SidebarProps {
    open: boolean;
    onClose: () => void;
    conversasNaoLidas: number;
    novaMensagem: boolean;
    resetarNovaMensagem: () => void;
}

export default function Sidebar({
    open,
    onClose,
    conversasNaoLidas,
    novaMensagem,
    resetarNovaMensagem,
}: SidebarProps) {
    const navRef = useRef<HTMLElement>(null);
    const { theme, toggle } = useTheme();
    const page = usePage<PageProps<{
        currentTenant?: { id: number; nome: string; slug: string; tipo_servico: TipoServico; modo_bot?: 'agendamento' | 'triagem' | null } | null;
        impersonando?: boolean;
        subscription?: SubscriptionInfo | null;
    }>>();

    const { auth, currentTenant, impersonando, tenantPapel, subscription } = page.props as typeof page.props & { tenantPapel?: string | null };
    const isSuperAdmin = auth.user.is_super_admin;
    const isAdmin      = isSuperAdmin || tenantPapel === 'admin';
    const currentUrl   = page.url;

    const tipoAtual = currentTenant?.tipo_servico ?? 'personalizado';
    const emTriagem = currentTenant?.modo_bot === 'triagem';

    const filterItems = (items: NavItem[]) =>
        items.filter(item =>
            (!item.tipos || item.tipos.includes(tipoAtual)) &&
            (!item.adminOnly || isAdmin) &&
            (!item.papeis || isSuperAdmin || item.papeis.includes(tenantPapel ?? '')) &&
            (!item.ocultoEmTriagem || !emTriagem) &&
            (!item.planos || item.planos.includes(subscription?.plano ?? 'starter') || subscription?.isento_cobranca)
        );

    const rawSections = (isSuperAdmin && !currentTenant) ? SECTIONS_SUPER_ADMIN : SECTIONS_TENANT;
    const sections = rawSections.map(section => ({
        ...section,
        items: filterItems(section.items),
    })).filter(section => section.items.length > 0);

    const matchesPath = (path: string): boolean =>
        currentUrl === path || currentUrl.startsWith(path + '/');

    const isNavActive = (item: NavItem): boolean => {
        // Entrada única do hub: ativa em qualquer sub-página de configuração.
        if (item.activePaths) {
            return item.activePaths.some(matchesPath);
        }
        if (item.path === '/painel' || item.path === '/superadmin') {
            return currentUrl === item.path || currentUrl === item.path + '/';
        }
        return matchesPath(item.path);
    };

    const pararImpersonar = () => router.delete(route('superadmin.impersonar.parar'));

    useEffect(() => {
        const nav = navRef.current;
        if (! nav) return;

        const savedPosition = Number(sessionStorage.getItem('agendou:sidebar-scroll') ?? 0);
        nav.scrollTop = Number.isFinite(savedPosition) ? savedPosition : 0;
    }, []);

    useEffect(() => {
        if (! open) return;

        const previousOverflow = document.body.style.overflow;
        const closeOnEscape = (event: KeyboardEvent) => {
            if (event.key === 'Escape') onClose();
        };

        document.body.style.overflow = 'hidden';
        window.addEventListener('keydown', closeOnEscape);

        return () => {
            document.body.style.overflow = previousOverflow;
            window.removeEventListener('keydown', closeOnEscape);
        };
    }, [open, onClose]);

    return (
        <>
            {/* Mobile overlay */}
            {open && (
                <div
                    className="anim-fade-in fixed inset-0 z-20 bg-black/60 backdrop-blur-xs lg:hidden" aria-hidden="true"
                    onClick={onClose}
                />
            )}

            <aside
                className={`glass-bar 
                    fixed inset-y-0 left-0 z-30 flex w-64 max-w-[calc(100vw-2rem)] flex-col lg:w-52
                    transition-transform duration-300 ease-[cubic-bezier(0.22,1,0.36,1)] motion-reduce:transition-none lg:static lg:translate-x-0 lg:z-auto
                    ${open ? 'translate-x-0' : '-translate-x-full'}
                `}
                style={{ borderRight: '1px solid var(--glass-border)' }}
            >
                {/* Logo */}
                <div className="px-4 py-4" style={{ borderBottom: '1px solid var(--border)' }}>
                    <div className="flex items-center justify-between">
                        <span className="font-titulo flex min-w-0 items-center gap-2 text-[17px] text-primary">
                            <span
                                aria-hidden
                                className="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-lg font-sans text-[13px] font-bold"
                                style={{ background: 'var(--jade)', color: 'var(--accent-contrast)' }}
                            >
                                {(currentTenant?.nome ?? 'P').trim().charAt(0).toUpperCase()}
                            </span>
                            <span className="truncate" title={currentTenant?.nome}>{currentTenant?.nome ?? 'Painel'}</span>
                        </span>
                    </div>
                    {isSuperAdmin && !currentTenant && (
                        <span className="mt-1 block text-[11px]" style={{ color: 'var(--accent)' }}>Super Admin</span>
                    )}
                </div>

                {/* Impersonation notice */}
                {impersonando && currentTenant && (
                    <div className="px-4 py-2 text-center text-[11px]" style={{ background: 'rgba(99,102,241,0.12)', borderBottom: '1px solid var(--border)' }}>
                        <span style={{ color: 'var(--accent)' }}>Modo suporte: </span>
                        <span className="text-primary">{currentTenant.nome}</span>
                    </div>
                )}

                {/* Nav */}
                <nav
                    ref={navRef}
                    className="scroll-hidden flex-1 overflow-y-auto py-2"
                    onScroll={(event) => sessionStorage.setItem('agendou:sidebar-scroll', String(event.currentTarget.scrollTop))}
                >
                    {sections.map(section => (
                        <div key={section.label} className="mb-3">
                            <span
                                className="mb-1 block px-4 text-[11px] font-semibold"
                                style={{ color: 'var(--text-3)' }}
                            >
                                {section.label}
                            </span>
                            <div className="space-y-0.5 px-2">
                                {section.items.map(item => {
                                    const active = isNavActive(item);
                                    return (
                                        <Link
                                            key={item.routeName}
                                            href={route(item.routeName)}
                                            prefetch
                                            onClick={onClose}
                                            className={`nav-item${active ? ' active' : ''}`}
                                        >
                                            <span style={{ flexShrink: 0 }}>
                                                <Icon d={item.icon} />
                                            </span>
                                            <span className="flex-1">{item.label}</span>
                                            {item.routeName === 'tenant.conversas.index' && conversasNaoLidas > 0 && (
                                                <span
                                                    className="ml-auto flex h-4 min-w-[16px] items-center justify-center rounded-full px-1 text-[10px] font-bold"
                                                    style={{ background: 'var(--accent)', color: 'var(--accent-contrast)' }}
                                                >
                                                    {conversasNaoLidas > 99 ? '99+' : conversasNaoLidas}
                                                </span>
                                            )}
                                        </Link>
                                    );
                                })}
                            </div>
                        </div>
                    ))}
                </nav>

                {/* Footer */}
                <div className="px-5 py-4" style={{ borderTop: '1px solid var(--border)' }}>
                    {impersonando && (
                        <button
                            onClick={pararImpersonar}
                            className="mb-3 w-full rounded-md border py-1.5 text-[11px] transition-colors hover:bg-accent/10"
                            style={{ borderColor: 'rgba(99,102,241,0.3)', color: 'var(--accent)' }}
                        >
                            ← Sair da impersonação
                        </button>
                    )}
                    <button
                        onClick={toggle}
                        className="sidebar-btn mb-3 flex items-center gap-2 px-2 py-1.5 text-[11px] w-full"
                        title={theme === 'dark' ? 'Mudar para modo claro' : 'Mudar para modo escuro'}
                    >
                        {theme === 'dark' ? (
                            <svg width={13} height={13} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" aria-hidden>
                                <circle cx="12" cy="12" r="5" />
                                <line x1="12" y1="1" x2="12" y2="3" />
                                <line x1="12" y1="21" x2="12" y2="23" />
                                <line x1="4.22" y1="4.22" x2="5.64" y2="5.64" />
                                <line x1="18.36" y1="18.36" x2="19.78" y2="19.78" />
                                <line x1="1" y1="12" x2="3" y2="12" />
                                <line x1="21" y1="12" x2="23" y2="12" />
                                <line x1="4.22" y1="19.78" x2="5.64" y2="18.36" />
                                <line x1="18.36" y1="5.64" x2="19.78" y2="4.22" />
                            </svg>
                        ) : (
                            <svg width={13} height={13} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" aria-hidden>
                                <path d="M21 12.79A9 9 0 1111.21 3 7 7 0 0021 12.79z" />
                            </svg>
                        )}
                        {theme === 'dark' ? 'Modo claro' : 'Modo escuro'}
                    </button>

                    <Link
                        href={route('profile.edit')}
                        className="sidebar-btn mb-1 flex items-center gap-1.5 px-2 py-1 text-[11px]"
                    >
                        <svg width={13} height={13} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" aria-hidden>
                            <path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/>
                            <circle cx="12" cy="7" r="4"/>
                        </svg>
                        {auth.user.name}
                    </Link>
                    <Link
                        href={route('logout')}
                        method="post"
                        as="button"
                        className="sidebar-btn flex items-center gap-1.5 px-2 py-1 text-[11px]"
                    >
                        <svg width={13} height={13} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" aria-hidden>
                            <path d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                        </svg>
                        Sair
                    </Link>
                </div>
            </aside>
            <ToastNovaMensagem visivel={novaMensagem} onFechar={resetarNovaMensagem} />
        </>
    );
}
