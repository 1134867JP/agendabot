import { Head } from '@inertiajs/react';
import PublicoLayout from '@/Layouts/PublicoLayout';
import { EstabelecimentoPublico } from '@/types/publico';

export default function Indisponivel({ estabelecimento }: { estabelecimento: EstabelecimentoPublico }) {
    return (
        <PublicoLayout estabelecimento={estabelecimento}>
            <Head title="Agendamento indisponível" />
            <section className="rounded-2xl border p-6 text-center" style={{ background: 'var(--bg-surface)', borderColor: 'var(--border)' }}>
                <p className="text-3xl" aria-hidden>📅</p>
                <h2 className="mt-3 text-xl font-semibold">Agendamento online indisponível</h2>
                <p className="mt-2 text-sm" style={{ color: 'var(--text-2)' }}>
                    No momento este estabelecimento não está recebendo agendamentos por aqui.
                    Fale com ele pelo WhatsApp para marcar seu horário.
                </p>
            </section>
        </PublicoLayout>
    );
}
