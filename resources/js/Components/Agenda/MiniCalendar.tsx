import { useState, useEffect } from 'react';
import { MONTHS, toISO } from './utils';

// ─── Mini Calendar ────────────────────────────────────────────────────────────

export function MiniCalendar({
    selected,
    onSelect,
    dotDates,
}: {
    selected: Date;
    onSelect: (d: Date) => void;
    dotDates: Set<string>;
}) {
    const [vm, setVm] = useState(() => new Date(selected.getFullYear(), selected.getMonth(), 1));

    useEffect(() => {
        setVm(new Date(selected.getFullYear(), selected.getMonth(), 1));
    // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [selected.getFullYear(), selected.getMonth()]);

    const hoje  = toISO(new Date());
    const selISO = toISO(selected);
    const year   = vm.getFullYear();
    const month  = vm.getMonth();

    const firstDow   = (new Date(year, month, 1).getDay() + 6) % 7; // Mon = 0
    const daysInMonth = new Date(year, month + 1, 0).getDate();

    const cells: (Date | null)[] = [];
    for (let i = 0; i < firstDow; i++) cells.push(null);
    for (let d = 1; d <= daysInMonth; d++) cells.push(new Date(year, month, d));
    while (cells.length % 7 !== 0) cells.push(null);

    const prev = () => setVm(month === 0 ? new Date(year - 1, 11, 1) : new Date(year, month - 1, 1));
    const next = () => setVm(month === 11 ? new Date(year + 1, 0, 1) : new Date(year, month + 1, 1));

    return (
        <div className="select-none px-3 pt-4 pb-3">
            {/* Month header */}
            <div className="mb-3 flex items-center justify-between">
                <button
                    type="button"
                    onClick={prev}
                    aria-label="Mês anterior"
                    className="flex h-10 w-10 items-center justify-center rounded-lg transition-colors hover:bg-(--bg-surface-2)"
                    style={{ color: 'var(--text-3)' }}
                >
                    <svg width={11} height={11} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round">
                        <path d="M15 18l-6-6 6-6"/>
                    </svg>
                </button>
                <span className="text-[12px] font-semibold" style={{ color: 'var(--text-1)' }}>
                    {MONTHS[month]} {year}
                </span>
                <button
                    type="button"
                    onClick={next}
                    aria-label="Próximo mês"
                    className="flex h-10 w-10 items-center justify-center rounded-lg transition-colors hover:bg-(--bg-surface-2)"
                    style={{ color: 'var(--text-3)' }}
                >
                    <svg width={11} height={11} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round">
                        <path d="M9 18l6-6-6-6"/>
                    </svg>
                </button>
            </div>

            {/* Weekday labels */}
            <div className="mb-1 grid grid-cols-7 text-center">
                {['S','T','Q','Q','S','S','D'].map((d, i) => (
                    <span key={i} style={{ fontSize: 10, color: 'var(--text-3)', fontWeight: 600 }}>{d}</span>
                ))}
            </div>

            {/* Day cells */}
            <div className="grid grid-cols-7">
                {cells.map((d, i) => {
                    if (!d) return <div key={i} style={{ height: 36 }} />;
                    const iso    = toISO(d);
                    const isSel  = iso === selISO;
                    const isToday = iso === hoje;
                    const hasDot = dotDates.has(iso);
                    return (
                        <button
                            key={i}
                            onClick={() => onSelect(d)}
                            className="relative flex flex-col items-center justify-center rounded-full transition-colors"
                            style={{
                                height: 36,
                                fontSize: 12,
                                fontWeight: isSel || isToday ? 600 : 400,
                                background: isSel ? 'var(--jade)' : 'transparent',
                                color: isSel ? 'var(--accent-contrast)' : isToday ? 'var(--jade)' : 'var(--text-2)',
                            }}
                        >
                            {d.getDate()}
                            {hasDot && !isSel && (
                                <span
                                    className="absolute block rounded-full"
                                    style={{ bottom: 2, width: 4, height: 4, background: isToday ? 'var(--jade)' : 'var(--text-3)' }}
                                />
                            )}
                        </button>
                    );
                })}
            </div>
        </div>
    );
}
