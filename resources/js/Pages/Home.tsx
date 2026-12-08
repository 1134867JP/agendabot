import { Head, Link } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import LandingLayout from '@/Layouts/LandingLayout';
import { VERDE, VERDE_CLARO, TINTA_SOBRE_VERDE } from '@/lib/marca';

// ── Paleta ────────────────────────────────────────────────────────────────────
const INDIGO = VERDE;
const JADE = VERDE_CLARO;

// ── Chat mockup ───────────────────────────────────────────────────────────────
const chatMessages = [
    { from: 'client', text: 'Oi! Quero marcar um horário com o João pra amanhã' },
    { from: 'bot',    text: 'Olá! Aqui estão os horários disponíveis amanhã:\n\n09:00 · 09:30 · 10:00 · 14:00 · 16:30' },
    { from: 'client', text: '10h ta bom' },
    { from: 'bot',    text: 'Horário confirmado.\nBarbeiro João — amanhã às 10:00\n\nAté lá!' },
];

function ChatMockup() {
    const [visible, setVisible] = useState(0);

    useEffect(() => {
        if (visible >= chatMessages.length) return;
        const t = setTimeout(() => setVisible(v => v + 1), 900 + visible * 500);
        return () => clearTimeout(t);
    }, [visible]);

    return (
        <div
            className="relative mx-auto w-64 overflow-hidden rounded-[28px] shadow-2xl"
            style={{ background: '#ECE5DD', border: '7px solid #2b3330' }}
        >
            {/* Status bar */}
            <div className="flex justify-between px-4 pt-2 text-[9px] font-medium text-white" style={{ background: '#075E54' }}>
                <span>9:41</span>
                <span>▮▮▮</span>
            </div>
            {/* Chat header */}
            <div className="flex items-center gap-2.5 px-3 pb-2.5 pt-1" style={{ background: '#075E54' }}>
                <div className="h-8 w-8 rounded-full bg-emerald-400 flex items-center justify-center text-[11px] font-bold text-emerald-900 shrink-0">B</div>
                <div>
                    <p className="text-[12px] font-semibold leading-tight text-white">Barbearia do João</p>
                    <div className="flex items-center gap-1">
                        <span className="h-1.5 w-1.5 rounded-full bg-emerald-400" />
                        <p className="text-[10px] text-emerald-200">online</p>
                    </div>
                </div>
            </div>

            {/* Messages */}
            <div className="min-h-60 space-y-2 px-2.5 py-3">
                {chatMessages.slice(0, visible).map((m, i) => (
                    <div
                        key={i}
                        className={`max-w-[88%] rounded-lg px-3 py-2 text-[11px] leading-relaxed shadow-xs ${
                            m.from === 'client'
                                ? 'ml-auto rounded-tr-none bg-[#DCF8C6] text-gray-800'
                                : 'rounded-tl-none bg-white text-gray-800'
                        }`}
                        style={{ whiteSpace: 'pre-line', animation: 'fadeUp 0.25s ease-out' }}
                    >
                        {m.text}
                        <span className="ml-1 text-[8px] text-gray-400">{i % 2 === 0 ? '10:32' : '10:33'}</span>
                    </div>
                ))}
                {visible > 0 && visible < chatMessages.length && (
                    <div className="flex gap-1 px-2 py-1">
                        {[0,1,2].map(i => (
                            <span
                                key={i}
                                className="h-1.5 w-1.5 rounded-full bg-gray-400 animate-bounce"
                                style={{ animationDelay: `${i * 0.15}s` }}
                            />
                        ))}
                    </div>
                )}
            </div>

            {/* Input bar */}
            <div className="flex items-center gap-2 px-3 py-2" style={{ background: '#f0f2f5' }}>
                <div className="flex-1 rounded-full bg-white px-3 py-1.5 text-[10px] text-gray-400">Mensagem</div>
                <div className="h-7 w-7 rounded-full flex items-center justify-center" style={{ background: '#075E54' }}>
                    <svg width={12} height={12} viewBox="0 0 24 24" fill="white" stroke="none">
                        <path d="M22 2L11 13M22 2L15 22l-4-9-9-4 20-7z" stroke="white" fill="none" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round"/>
                    </svg>
                </div>
            </div>
        </div>
    );
}

// ── Floating notification cards ────────────────────────────────────────────────
function FloatCard({ text, sub, style, className = '' }: { text: string; sub: string; style: React.CSSProperties; className?: string }) {
    return (
        <div
            className={`absolute flex items-center gap-2.5 rounded-2xl px-3.5 py-2.5 shadow-xl ${className}`}
            style={{
                background: 'rgba(31,38,36,0.94)',
                border: '1px solid rgba(255,255,255,0.1)',
                backdropFilter: 'blur(12px)',
                animation: 'floatCard 0.4s ease-out forwards',
                opacity: 0,
                ...style,
            }}
        >
            <div>
                <p className="text-[11px] font-semibold text-white leading-tight">{text}</p>
                <p className="text-[10px] leading-tight" style={{ color: 'rgba(255,255,255,0.45)' }}>{sub}</p>
            </div>
        </div>
    );
}

// ── Feature icons (SVG) ───────────────────────────────────────────────────────
function FeatureIcon({ path }: { path: string }) {
    return (
        <svg width={22} height={22} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.6" strokeLinecap="round" strokeLinejoin="round">
            <path d={path} />
        </svg>
    );
}

const features = [
    {
        icon: 'M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z',
        title: 'Conversa natural no WhatsApp',
        desc: 'O cliente conversa normalmente e recebe horários disponíveis, confirmação e lembretes no mesmo canal.',
        color: INDIGO,
    },
    {
        icon: 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z',
        title: 'Agenda visual completa',
        desc: 'Veja todos os horários do dia em uma grade clara. Crie reservas manuais em segundos quando o cliente ligar.',
        color: JADE,
    },
    {
        icon: 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z',
        title: 'Atendimento humano quando precisar',
        desc: 'Assuma a conversa com um clique. O bot reconhece quando passar para você e avisa na hora.',
        color: VERDE_CLARO,
    },
];

const segments = [
    { slug: 'barbearias', title: 'Barbearias e salões', desc: 'Gerencie seus barbeiros, coloristas e horários — tudo sem planilha.' },
    { slug: 'quadras', title: 'Quadras esportivas', desc: 'Futsal, beach tennis, padel — reservas automáticas 24h por dia.' },
    { slug: 'clinicas', title: 'Clínicas e consultórios', desc: 'Dentistas, psicólogos, fisioterapeutas: confirmação automática de consultas.' },
    { slug: 'esteticas', title: 'Estéticas e spas', desc: 'Manicures, depilação, massagens — agendadas pelo WhatsApp sem te interromper.' },
];

const steps = [
    {
        n: '01',
        title: 'Conecte seu WhatsApp',
        desc: 'No painel, escaneie o QR Code ou digite um código no próprio celular. Leva uns 2 minutos.',
        color: JADE,
    },
    {
        n: '02',
        title: 'Cadastre seus profissionais',
        desc: 'Adicione quem atende, os serviços e os horários disponíveis. Simples assim.',
        color: INDIGO,
    },
    {
        n: '03',
        title: 'Clientes agendam sozinhos',
        desc: 'O bot conversa, entende e confirma automaticamente. Você só aparece no final.',
        color: VERDE_CLARO,
    },
];

// ── Main component ─────────────────────────────────────────────────────────────
export default function Home() {
    const [cardsVisible, setCardsVisible] = useState(false);

    useEffect(() => {
        const t = setTimeout(() => setCardsVisible(true), 1800);
        return () => clearTimeout(t);
    }, []);

    return (
        <LandingLayout currentPage="home">
            <Head title="Agendabot — Agendamento automático via WhatsApp" />

            <style>{`
                @keyframes fadeUp {
                    from { opacity: 0; transform: translateY(6px); }
                    to   { opacity: 1; transform: translateY(0); }
                }
                @keyframes floatCard {
                    from { opacity: 0; transform: translateY(8px) scale(0.97); }
                    to   { opacity: 1; transform: translateY(0) scale(1); }
                }
                @keyframes float {
                    0%, 100% { transform: translateY(0px); }
                    50%       { transform: translateY(-6px); }
                }
            `}</style>

            {/* ── Hero ──────────────────────────────────────────────────────── */}
            <section className="relative flex flex-col items-center justify-center overflow-hidden px-5 pb-14 pt-24 sm:min-h-screen sm:px-6 sm:pb-16">

                <div className="relative z-10 mx-auto grid max-w-6xl gap-8 sm:gap-12 lg:grid-cols-2 lg:items-center">
                    {/* Copy */}
                    <div>
                        <h1 className="font-titulo text-[40px] leading-[1.04] sm:text-5xl lg:text-[60px]" style={{ color: 'rgba(238,241,237,0.97)', fontStretch: '118%', fontWeight: 700 }}>
                            Seu WhatsApp agenda enquanto você trabalha.
                        </h1>

                        <p className="mt-6 max-w-md text-[17px] leading-relaxed" style={{ color: 'rgba(238,241,237,0.72)' }}>
                            O cliente manda mensagem, o bot mostra os horários livres e confirma. Você só abre o caderno e vê quem vem.
                        </p>

                        <div className="mt-8 flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center">
                            <Link
                                href={route('onboarding.step1')}
                                className="inline-flex w-full items-center justify-center gap-2 rounded-xl px-6 py-3.5 text-[15px] font-semibold transition-colors hover:brightness-105 sm:w-auto"
                                style={{ background: INDIGO, color: TINTA_SOBRE_VERDE }}
                            >
                                Testar 14 dias grátis
                            </Link>
                            <a
                                href="#como-funciona"
                                className="w-full rounded-xl px-6 py-3.5 text-center text-sm font-medium transition-all hover:bg-white/5 sm:w-auto"
                                style={{ color: 'rgba(232,230,225,0.65)', border: '1px solid rgba(255,255,255,0.12)' }}
                            >
                                Ver como funciona
                            </a>
                        </div>

                        {/* Trust line */}
                        <div className="mt-5 flex flex-col items-start gap-2 text-[13px] sm:flex-row sm:flex-wrap sm:items-center sm:gap-4" style={{ color: 'rgba(238,241,237,0.6)' }}>
                            {['Sem cartão para começar', 'Setup em 5 minutos', 'Cancele quando quiser'].map((t, i) => (
                                <span key={i} className="flex items-center gap-1.5">
                                    <svg width={10} height={10} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round" style={{ color: JADE }}>
                                        <polyline points="20 6 9 17 4 12"/>
                                    </svg>
                                    {t}
                                </span>
                            ))}
                        </div>
                    </div>

                    {/* Mockup + floating cards */}
                    <div className="flex justify-center lg:justify-end">
                        <div className="relative px-3 py-8 sm:px-10 sm:py-12 sm:pr-[60px]">

                            {/* Phone with subtle float */}
                            <div>
                                <ChatMockup />
                            </div>

                            {/* Floating notification cards */}
                            {cardsVisible && (
                                <>
                                    <FloatCard
                                                                                text="Novo agendamento"
                                        sub="Kauê — amanhã às 10:00"
                                        style={{ top: '8px', right: '0', animationDelay: '0s' }}
                                        className="hidden sm:flex"
                                    />
                                    <FloatCard
                                                                                text="14 reservas confirmadas"
                                        sub="hoje via WhatsApp"
                                        style={{ bottom: '40px', left: '0', animationDelay: '0.2s' }}
                                        className="hidden sm:flex"
                                    />
                                    <FloatCard
                                                                                text="Cliente respondeu"
                                        sub="às 15h fica ótimo"
                                        style={{ top: '50%', right: '0', animationDelay: '0.4s' }}
                                        className="hidden sm:flex"
                                    />
                                </>
                            )}
                        </div>
                    </div>
                </div>

                {/* Scroll hint */}
                <div className="absolute bottom-8 left-1/2 -translate-x-1/2 flex flex-col items-center gap-1.5 opacity-30">
                    <svg width={16} height={16} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" className="animate-bounce">
                        <path d="M12 5v14M5 12l7 7 7-7"/>
                    </svg>
                </div>
            </section>

            {/* ── Stats bar ─────────────────────────────────────────────────── */}
            <div style={{ background: 'rgba(255,255,255,0.025)', borderTop: '1px solid rgba(255,255,255,0.06)', borderBottom: '1px solid rgba(255,255,255,0.06)' }}>
                <div className="mx-auto flex max-w-4xl flex-wrap items-center justify-center gap-10 px-6 py-7">
                    {[
                        { n: '14 dias', label: 'trial sem cartão' },
                        { n: '5 min', label: 'para configurar' },
                        { n: '24 h', label: 'atendimento automático' },
                        { n: '0', label: 'planilhas necessárias' },
                    ].map(s => (
                        <div key={s.n} className="flex flex-col items-center gap-0.5">
                            <span
                                className="text-2xl font-bold"
                                style={{ fontFamily: 'var(--font-titulo)', fontStretch: '112%', fontWeight: 650, color: 'rgba(232,230,225,0.9)' }}
                            >
                                {s.n}
                            </span>
                            <span className="text-xs" style={{ color: 'rgba(232,230,225,0.4)' }}>{s.label}</span>
                        </div>
                    ))}
                </div>
            </div>

            {/* ── Como funciona ─────────────────────────────────────────────── */}
            <section id="como-funciona" className="px-6 py-28">
                <div className="mx-auto max-w-4xl">
                    <div className="mb-16 text-center">
                        <h2
                            className="text-4xl leading-tight"
                            style={{ fontFamily: 'var(--font-titulo)', fontStretch: '112%', fontWeight: 650, color: 'rgba(232,230,225,0.95)' }}
                        >
                            Pronto para receber agendamentos em menos de uma tarde.
                        </h2>
                    </div>

                    <ol className="mx-auto grid max-w-3xl gap-10 md:grid-cols-3 md:gap-8">
                        {steps.map(s => (
                            <li key={s.n} className="border-t pt-5" style={{ borderColor: 'rgba(238,241,237,0.12)' }}>
                                <span
                                    className="block text-[28px] leading-none"
                                    style={{ color: VERDE, fontFamily: 'var(--font-titulo)', fontStretch: '112%', fontWeight: 650 }}
                                >
                                    {Number(s.n)}
                                </span>
                                <h3 className="mt-4 mb-2 text-[16px] font-semibold" style={{ color: 'rgba(232,230,225,0.92)' }}>
                                    {s.title}
                                </h3>
                                <p className="text-sm leading-relaxed" style={{ color: 'rgba(232,230,225,0.55)' }}>
                                    {s.desc}
                                </p>
                            </li>
                        ))}
                    </ol>
                </div>
            </section>

            {/* ── Para quem ─────────────────────────────────────────────────── */}
            <section id="para-quem" className="px-6 py-20" style={{ borderTop: '1px solid rgba(255,255,255,0.05)' }}>
                <div className="mx-auto max-w-4xl">
                    <div className="mb-14 flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between">
                        <div>
                            <h2
                                className="text-4xl"
                                style={{ fontFamily: 'var(--font-titulo)', fontStretch: '112%', fontWeight: 650, color: 'rgba(232,230,225,0.9)' }}
                            >
                                Qualquer negócio que agenda.
                            </h2>
                        </div>
                        <p className="max-w-xs text-sm leading-relaxed" style={{ color: 'rgba(232,230,225,0.35)' }}>
                            Se o seu cliente precisa de horário, o Agendabot resolve.
                        </p>
                    </div>

                    {/* Tabela editorial — linha por segmento */}
                    <div style={{ border: '1px solid rgba(255,255,255,0.07)', borderRadius: '16px', overflow: 'hidden' }}>
                        {segments.map((s, i) => (
                            <Link
                                href={route('landing.segmento', { segmento: s.slug })}
                                key={s.title}
                                className="group flex flex-col items-start gap-2 px-5 py-5 transition-colors duration-150 sm:flex-row sm:items-center sm:gap-6 sm:px-6"
                                style={{
                                    borderTop: i > 0 ? '1px solid rgba(255,255,255,0.06)' : 'none',
                                    background: 'rgba(255,255,255,0.02)',
                                }}
                                onMouseEnter={e => { (e.currentTarget as HTMLElement).style.background = `${JADE}07`; }}
                                onMouseLeave={e => { (e.currentTarget as HTMLElement).style.background = 'rgba(255,255,255,0.02)'; }}
                            >

                                {/* Title */}
                                <h3
                                    className="w-auto shrink-0 text-[15px] font-semibold leading-tight sm:w-40"
                                    style={{ color: 'rgba(232,230,225,0.88)' }}
                                >
                                    {s.title}
                                </h3>

                                {/* Divider */}
                                <div className="hidden h-px flex-1 sm:block" style={{ background: 'rgba(255,255,255,0.06)' }} />

                                {/* Desc */}
                                <p className="flex-1 text-left text-sm leading-relaxed sm:text-right" style={{ color: 'rgba(232,230,225,0.42)' }}>
                                    {s.desc}
                                </p>
                            </Link>
                        ))}
                    </div>

                    {/* Marquee de tipos de negócio */}
                    <div className="mt-10 overflow-hidden" style={{ maskImage: 'linear-gradient(to right, transparent 0%, black 8%, black 92%, transparent 100%)', WebkitMaskImage: 'linear-gradient(to right, transparent 0%, black 8%, black 92%, transparent 100%)' }}>
                        <div className="marquee-track flex w-max gap-2.5">
                            {[
                                'Barbearias', 'Salões', 'Clínicas odontológicas', 'Quadras de futsal',
                                'Beach tennis', 'Padel', 'Psicólogos', 'Fisioterapeutas',
                                'Manicures', 'Depilação', 'Massagem', 'Pilates', 'Personal trainer',
                                'Tatuagem', 'Nutricionistas', 'Esteticistas',
                                'Barbearias', 'Salões', 'Clínicas odontológicas', 'Quadras de futsal',
                                'Beach tennis', 'Padel', 'Psicólogos', 'Fisioterapeutas',
                                'Manicures', 'Depilação', 'Massagem', 'Pilates', 'Personal trainer',
                                'Tatuagem', 'Nutricionistas', 'Esteticistas',
                            ].map((item, i) => (
                                <span
                                    key={i}
                                    className="flex-none whitespace-nowrap rounded-full px-3.5 py-1.5 text-[12px] font-medium"
                                    style={{
                                        color: 'rgba(232,230,225,0.45)',
                                        border: '1px solid rgba(255,255,255,0.07)',
                                        background: 'rgba(255,255,255,0.025)',
                                    }}
                                >
                                    {item}
                                </span>
                            ))}
                        </div>
                    </div>
                </div>
            </section>

            {/* ── Features ──────────────────────────────────────────────────── */}
            <section id="funcionalidades" className="px-6 py-24">
                <div className="mx-auto max-w-4xl">
                    <div className="mb-14 text-center">
                        <h2
                            className="text-4xl"
                            style={{ fontFamily: 'var(--font-titulo)', fontStretch: '112%', fontWeight: 650, color: 'rgba(232,230,225,0.9)' }}
                        >
                            Tudo o que você precisa, nada do que não precisa.
                        </h2>
                    </div>

                    <div className="grid gap-4 md:grid-cols-3">
                        {features.map(f => (
                            <div
                                key={f.title}
                                className="rounded-2xl p-6 transition-all duration-200"
                                style={{
                                    background: 'rgba(255,255,255,0.03)',
                                    border: '1px solid rgba(255,255,255,0.07)',
                                }}
                                onMouseEnter={e => {
                                    (e.currentTarget as HTMLElement).style.background = `${f.color}06`;
                                    (e.currentTarget as HTMLElement).style.boxShadow = `0 8px 32px -8px ${f.color}20`;
                                }}
                                onMouseLeave={e => {
                                    (e.currentTarget as HTMLElement).style.background = 'rgba(255,255,255,0.03)';
                                    (e.currentTarget as HTMLElement).style.boxShadow = 'none';
                                }}
                            >
                                <div className="mb-5" style={{ color: f.color }}>
                                    <FeatureIcon path={f.icon} />
                                </div>
                                <h3 className="mb-2 text-[15px] font-semibold leading-snug" style={{ color: 'rgba(232,230,225,0.9)' }}>
                                    {f.title}
                                </h3>
                                <p className="text-sm leading-relaxed" style={{ color: 'rgba(232,230,225,0.45)' }}>
                                    {f.desc}
                                </p>
                            </div>
                        ))}
                    </div>
                </div>
            </section>

            {/* ── CTA final ─────────────────────────────────────────────────── */}
            <section className="relative px-6 py-28 overflow-hidden" style={{ borderTop: '1px solid rgba(255,255,255,0.05)' }}>
                <div className="relative mx-auto max-w-2xl text-center">
                    <h2
                        className="mb-4 text-4xl leading-tight sm:text-5xl sm:leading-none"
                        style={{ fontFamily: 'var(--font-titulo)', fontStretch: '112%', fontWeight: 650, color: 'rgba(232,230,225,0.95)' }}
                    >
                        Chega de anotar horário no bloco de notas.
                    </h2>
                    <p className="mb-10 text-base" style={{ color: 'rgba(232,230,225,0.45)' }}>
                        14 dias gratuitos. Sem cartão. Cancele quando quiser.
                    </p>

                    <Link
                        href={route('onboarding.step1')}
                        className="inline-flex items-center gap-2.5 rounded-2xl px-8 py-4 text-base font-semibold transition-all hover:brightness-110 hover:-translate-y-0.5"
                        style={{ background: INDIGO, color: TINTA_SOBRE_VERDE }}
                    >
                        Criar minha conta grátis
                    </Link>

                    <div className="mt-6 flex flex-wrap items-center justify-center gap-5 text-[12px]" style={{ color: 'rgba(232,230,225,0.3)' }}>
                        {['Sem cartão de crédito', 'Setup em 5 minutos', '14 dias grátis'].map((t, i) => (
                            <span key={i} className="flex items-center gap-1.5">
                                <svg width={10} height={10} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round" style={{ color: JADE }}>
                                    <polyline points="20 6 9 17 4 12"/>
                                </svg>
                                {t}
                            </span>
                        ))}
                    </div>
                </div>
            </section>

        </LandingLayout>
    );
}
