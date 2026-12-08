import { Link, usePage } from '@inertiajs/react';
import { CSSProperties, useState } from 'react';
import { PageProps, Tenant } from '@/types';
import QuickActions from '@/Components/Layout/QuickActions';

interface SharedProps extends PageProps {
    currentTenant?: Tenant | null;
}

const items = [
    {
        label: 'Hoje',
        routeName: 'tenant.dashboard',
        path: '/painel',
        icon: 'M3 10.5 12 3l9 7.5M5 9.5V21h14V9.5M9 21v-7h6v7',
    },
    {
        label: 'Agenda',
        routeName: 'tenant.agenda',
        path: '/painel/agenda',
        activePaths: ['/painel/agenda', '/painel/agendamentos'],
        schedulingOnly: true,
        icon: 'M8 3v4m8-4v4M4 10h16M5 5h14a1 1 0 0 1 1 1v14H4V6a1 1 0 0 1 1-1Z',
    },
    {
        label: 'Conversas',
        routeName: 'tenant.conversas.index',
        path: '/painel/conversas',
        icon: 'M21 12a8 8 0 0 1-8 8 9 9 0 0 1-4-.9L3 20l1.2-3.4A8 8 0 1 1 21 12Z',
    },
    {
        label: 'Clientes',
        routeName: 'tenant.clientes.index',
        path: '/painel/clientes',
        icon: 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm13 10v-2a4 4 0 0 0-3-3.87',
    },
];

const EASE = 'duration-300 ease-[cubic-bezier(0.3,0.8,0.2,1)] motion-reduce:transition-none';

/**
 * Navegação inferior (celular e tablet): ilha de vidro flutuante, com o conteúdo
 * esmaecendo por trás. A aba ativa abre numa pílula com o rótulo; as outras mostram
 * só o ícone. As larguras são frações fixas da barra (ativa = 2 partes, demais = 1),
 * então a posição da pílula sai só do índice da aba. O "+" de ações rápidas fica
 * à direita, dentro da ilha.
 */
export default function BottomNavigation({ conversasNaoLidas = 0 }: { conversasNaoLidas?: number }) {
    const page = usePage<SharedProps>();
    const tenant = page.props.currentTenant;
    const currentUrl = page.url;
    // A pílula responde já no toque, sem esperar a página nova. Vale até a URL mudar.
    const [tocado, setTocado] = useState<{ index: number; from: string } | null>(null);

    if (!tenant) return null;

    const schedulingEnabled = (tenant.modo_bot ?? 'agendamento') === 'agendamento';
    const visibleItems = items.filter(item => !item.schedulingOnly || schedulingEnabled);

    const isActive = (item: typeof items[number]) => {
        if (item.activePaths) return item.activePaths.some(path => currentUrl === path || currentUrl.startsWith(`${path}/`));
        if (item.path === '/painel') return currentUrl === '/painel' || currentUrl === '/painel/';
        return currentUrl === item.path || currentUrl.startsWith(`${item.path}/`);
    };

    const rotaIndex = visibleItems.findIndex(isActive);
    const activeIndex = tocado?.from === currentUrl ? tocado.index : rotaIndex;
    // n abas: a ativa ocupa 2 partes e as outras 1 parte cada.
    const parte = 100 / (visibleItems.length + 1);

    return (
        <>
            <div
                aria-hidden
                data-esconde-com-teclado
                className="pointer-events-none fixed inset-x-0 bottom-0 z-20 h-28 lg:hidden print:hidden"
                style={{ background: 'linear-gradient(to top, var(--bg-app) 15%, color-mix(in srgb, var(--bg-app) 80%, transparent) 55%, transparent)' }}
            />
            <nav
                aria-label="Navegação principal"
                data-esconde-com-teclado
                className="pointer-events-none fixed inset-x-0 bottom-0 z-30 flex justify-center px-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] lg:hidden print:hidden"
            >
                <div className="nav-glass pointer-events-auto flex h-16 w-full max-w-lg items-stretch gap-1.5 rounded-[24px] p-1.5">
                    <div className="relative min-w-0 flex-1">
                        {activeIndex >= 0 && (
                            <span
                                aria-hidden
                                style={{ '--tab': activeIndex, '--parte': `${parte}%` } as CSSProperties}
                                className={`absolute inset-y-0 left-[calc(var(--tab)*var(--parte))] w-[calc(2*var(--parte))] rounded-[18px] bg-(--accent-light) transition-[left] ${EASE}`}
                            />
                        )}
                        <ul className="relative flex h-full">
                            {visibleItems.map((item, index) => {
                                const ativo = index === activeIndex;
                                const badge = item.routeName === 'tenant.conversas.index' && conversasNaoLidas > 0 ? conversasNaoLidas : 0;
                                return (
                                    <li
                                        key={item.routeName}
                                        className={`flex min-w-0 transition-[width] ${EASE}`}
                                        style={{ width: `${ativo ? 2 * parte : parte}%` }}
                                    >
                                        <Link
                                            href={route(item.routeName)}
                                            prefetch
                                            onClick={() => setTocado({ index, from: currentUrl })}
                                            aria-current={index === rotaIndex ? 'page' : undefined}
                                            className="flex min-w-0 flex-1 items-center justify-center rounded-[18px] text-[13px] font-semibold transition-colors"
                                            style={{ color: ativo ? 'var(--accent)' : 'var(--text-2)' }}
                                        >
                                            <span className="relative grid shrink-0 place-items-center">
                                                <svg
                                                    width={22}
                                                    height={22}
                                                    viewBox="0 0 24 24"
                                                    fill={ativo ? 'currentColor' : 'none'}
                                                    fillOpacity={ativo ? 0.16 : undefined}
                                                    stroke="currentColor"
                                                    strokeWidth={ativo ? 2.2 : 1.8}
                                                    strokeLinecap="round"
                                                    strokeLinejoin="round"
                                                    aria-hidden
                                                >
                                                    <path d={item.icon} />
                                                </svg>
                                                {badge > 0 && (
                                                    <span
                                                        aria-hidden
                                                        className="absolute -right-2.5 -top-2 grid h-[18px] min-w-[18px] place-items-center rounded-full px-1 text-[10px] font-bold leading-none text-white"
                                                        style={{ background: 'var(--accent)', color: 'var(--accent-contrast)', boxShadow: '0 0 0 2px var(--bg-surface)' }}
                                                    >
                                                        {badge > 99 ? '99+' : badge}
                                                    </span>
                                                )}
                                            </span>
                                            <span
                                                className={`overflow-hidden whitespace-nowrap transition-[max-width,margin,opacity] ${EASE} ${ativo ? 'ml-1.5 max-w-24 opacity-100' : 'ml-0 max-w-0 opacity-0'}`}
                                            >
                                                {item.label}
                                            </span>
                                            {badge > 0 && <span className="sr-only">, {badge} {badge === 1 ? 'conversa não lida' : 'conversas não lidas'}</span>}
                                        </Link>
                                    </li>
                                );
                            })}
                        </ul>
                    </div>
                    <QuickActions />
                </div>
            </nav>
        </>
    );
}
