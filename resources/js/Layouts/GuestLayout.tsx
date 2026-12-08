import { Link } from '@inertiajs/react';
import { PropsWithChildren } from 'react';
import ForceDark from '@/Components/ForceDark';

export default function Guest({ children }: PropsWithChildren) {
    return (
        <ForceDark>
            <div
                className="relative flex min-h-dvh items-center justify-center overflow-hidden px-4 py-8"
                style={{ background: 'var(--bg-app)' }}
            >

                <div className="relative w-full max-w-md">
                    <Link href={route('home')} className="anim-fade-in mb-7 flex items-center justify-center gap-2.5">
                        <span
                            className="flex h-9 w-9 items-center justify-center rounded-lg text-sm font-bold"
                            style={{ background: 'var(--accent)', color: 'var(--accent-contrast)' }}
                        >
                            A
                        </span>
                        <span
                            className="text-2xl text-primary"
                            style={{ fontFamily: 'var(--font-titulo)', fontStretch: '112%', fontWeight: 650, letterSpacing: '-0.02em' }}
                        >
                            Agendabot
                        </span>
                    </Link>

                    <main className="anim-scale-in card overflow-hidden p-5 sm:p-7" style={{ animationDelay: '60ms' }}>
                        {children}
                    </main>

                    <p className="mt-5 text-center text-xs text-muted">© {new Date().getFullYear()} Agendabot</p>
                </div>
            </div>
        </ForceDark>
    );
}
