import { ReactNode } from 'react';

interface PageHeaderProps {
    title: string;
    subtitle?: string;
    eyebrow?: string;
    actions?: ReactNode;
}

export default function PageHeader({ title, subtitle, eyebrow, actions }: PageHeaderProps) {
    return (
        // Ações ao lado do título quando cabem (inclusive no celular); se não
        // couberem, descem para a linha de baixo sozinhas.
        <div className="mb-6 flex flex-wrap items-end justify-between gap-x-4 gap-y-3">
            <div className="min-w-0 flex-1 basis-56">
                {eyebrow && (
                    <p className="mb-1 text-[11px] font-semibold uppercase tracking-widest" style={{ color: 'var(--accent)' }}>
                        {eyebrow}
                    </p>
                )}
                <h1 className="page-title text-2xl leading-tight sm:text-[28px]">{title}</h1>
                {subtitle && (
                    <p className="mt-1.5 max-w-2xl text-sm leading-6 text-secondary">{subtitle}</p>
                )}
            </div>
            {actions && <div className="flex shrink-0 flex-wrap items-center gap-2">{actions}</div>}
        </div>
    );
}
