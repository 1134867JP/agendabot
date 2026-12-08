import { Link, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { PageProps, Tenant } from '@/types';

interface SharedProps extends PageProps {
    currentTenant?: Tenant | null;
}

const PlusIcon = () => (
    <svg aria-hidden="true" focusable="false" width={20} height={20} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round">
        <path d="M12 5v14M5 12h14" />
    </svg>
);

export default function QuickActions() {
    const page = usePage<SharedProps>();
    const { currentTenant } = page.props;
    const [open, setOpen] = useState(false);
    const ref = useRef<HTMLDivElement>(null);
    const buttonRef = useRef<HTMLButtonElement>(null);
    const modoAgendamento = (currentTenant?.modo_bot ?? 'agendamento') === 'agendamento';
    // Na agenda, o "+" agenda direto no dia aberto, sem menu e sem sair da tela.
    const caminho = page.url.split('?')[0];
    const agendaDireto = modoAgendamento && (caminho === '/painel/agenda' || caminho === '/painel/agenda/');

    useEffect(() => {
        if (!open) return;

        const closeOnOutsideClick = (event: PointerEvent) => {
            if (ref.current && !ref.current.contains(event.target as Node)) setOpen(false);
        };

        const closeOnEscape = (event: KeyboardEvent) => {
            if (event.key !== 'Escape') return;

            setOpen(false);
            buttonRef.current?.focus();
        };

        document.addEventListener('pointerdown', closeOnOutsideClick);
        document.addEventListener('keydown', closeOnEscape);

        return () => {
            document.removeEventListener('pointerdown', closeOnOutsideClick);
            document.removeEventListener('keydown', closeOnEscape);
        };
    }, [open]);

    if (!currentTenant) return null;

    const actions = [
        ...(modoAgendamento ? [
            {
                href: route('tenant.agendamentos.index', { novo: 1 }),
                label: 'Agendar cliente',
                description: 'Escolha data, horário e atendente',
                icon: 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z',
            },
            {
                href: route('tenant.agenda'),
                label: 'Ver horários',
                description: 'Consulte disponibilidade e bloqueios',
                icon: 'M3 12h18M12 3v18',
            },
        ] : []),
        {
            href: route('tenant.conversas.index', { nova: 1 }),
            label: 'Nova conversa',
            description: 'Inicie um atendimento no WhatsApp',
            icon: 'M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z',
        },
        {
            href: route('tenant.clientes.index'),
            label: 'Localizar cliente',
            description: 'Consulte histórico e contatos',
            icon: 'M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2M9 11a4 4 0 100-8 4 4 0 000 8z',
        },
    ];

    return (
        <div ref={ref} className="relative flex shrink-0 items-stretch">
            {open && (
                <nav
                    id="quick-actions-menu"
                    aria-labelledby="quick-actions-title"
                    className="glass-pop anim-sheet-up fixed inset-x-4 bottom-[calc(5.75rem+env(safe-area-inset-bottom))] z-50 max-h-[calc(100dvh-7rem)] overflow-x-hidden overflow-y-auto overscroll-contain rounded-2xl shadow-2xl"
                    style={{ border: '1px solid var(--border-strong)' }}
                >
                    <div className="px-4 py-3" style={{ borderBottom: '1px solid var(--border)' }}>
                        <p id="quick-actions-title" className="text-sm font-semibold text-primary">Ação rápida</p>
                        <p className="mt-0.5 text-xs" style={{ color: 'var(--text-3)' }}>
                            {modoAgendamento ? 'Agende ou atenda sem procurar no menu.' : 'Atenda clientes sem sair do seu fluxo.'}
                        </p>
                    </div>
                    <div className="anim-list p-2">
                        {actions.map(action => (
                            <Link
                                key={action.label}
                                href={action.href}
                                onClick={() => setOpen(false)}
                                className="flex min-h-14 items-center gap-3 rounded-xl px-3 py-2.5 transition-colors hover:bg-(--bg-surface-2) focus-visible:outline-solid focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-(--accent) active:bg-(--bg-surface-2) motion-reduce:transition-none"
                            >
                                <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg" style={{ background: 'var(--accent-light)', color: 'var(--accent)' }}>
                                    <svg aria-hidden="true" focusable="false" width={16} height={16} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round">
                                        <path d={action.icon} />
                                    </svg>
                                </span>
                                <span className="min-w-0">
                                    <span className="block text-sm font-medium text-primary">{action.label}</span>
                                    <span className="block text-xs" style={{ color: 'var(--text-3)' }}>{action.description}</span>
                                </span>
                            </Link>
                        ))}
                    </div>
                </nav>
            )}

            <button
                ref={buttonRef}
                type="button"
                onClick={() => {
                    if (agendaDireto) {
                        window.dispatchEvent(new CustomEvent('agenda:novo'));
                        return;
                    }
                    setOpen(value => !value);
                }}
                aria-controls={agendaDireto ? undefined : 'quick-actions-menu'}
                aria-expanded={agendaDireto ? undefined : open}
                aria-label={agendaDireto ? 'Novo agendamento neste dia' : open ? 'Fechar ações rápidas' : 'Abrir ações rápidas'}
                title={agendaDireto ? 'Agendar' : open ? 'Fechar' : 'Novo'}
                className="flex aspect-square h-full items-center justify-center rounded-[18px] shadow-md transition-[filter,transform] hover:brightness-110 active:scale-95 focus-visible:outline-solid focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--accent) motion-reduce:transition-none"
                style={{ background: 'var(--accent)', color: 'var(--accent-contrast)' }}
            >
                <span aria-hidden="true" className={'transition-transform duration-300 motion-reduce:transition-none ' + (open ? 'rotate-45' : '')}>
                    <PlusIcon />
                </span>
            </button>
        </div>
    );
}
