import { Head, Link } from '@inertiajs/react';
import LandingLayout from '@/Layouts/LandingLayout';
import { DATA_ATUALIZACAO, PRIVACIDADE, TERMOS } from '@/conteudo/landing/legal';

/* Termos (/termos) e Privacidade (/privacidade). Textos em conteudo/landing/legal.ts. */

interface Props {
    kind: 'terms' | 'privacy';
    legal: {
        version: string;
        entity_name: string;
        entity_document?: string | null;
        contact_email?: string | null;
    };
}

export default function Legal({ kind, legal }: Props) {
    const isTerms = kind === 'terms';
    const title = isTerms ? 'Termos de Uso' : 'Política de Privacidade';
    const sections = isTerms ? TERMOS : PRIVACIDADE;

    return (
        <LandingLayout>
            <Head title={title} />
            <article className="mx-auto max-w-3xl px-5 pb-20 pt-24 sm:px-6 sm:pt-32">
                <Link href={route('home')} className="inline-flex min-h-11 items-center text-sm text-site-verde">← Voltar ao início</Link>
                <h1 className="font-titulo mt-4 text-[32px] leading-tight text-site-texto sm:text-4xl">{title}</h1>
                <p className="mt-3 text-sm text-site-texto-3">Versão {legal.version} · última atualização em {DATA_ATUALIZACAO}</p>

                <div className="mt-10 space-y-8 text-[15px] leading-7 text-site-texto-2 sm:text-sm">
                    {sections.map(([heading, body]) => (
                        <section key={heading}>
                            <h2 className="text-lg font-semibold text-site-texto">{heading}</h2>
                            <p className="mt-2">{body}</p>
                        </section>
                    ))}

                    <section className="rounded-xl border border-site-borda bg-site-superficie p-5">
                        <h2 className="text-lg font-semibold text-site-texto">Responsável e contato</h2>
                        <p className="mt-2 break-words">{legal.entity_name}{legal.entity_document ? ` · ${legal.entity_document}` : ''}</p>
                        {legal.contact_email
                            ? <a href={`mailto:${legal.contact_email}`} className="mt-1 inline-block break-all text-site-verde underline">{legal.contact_email}</a>
                            : <p className="mt-1 text-amber-300">O canal de privacidade será informado antes da abertura pública.</p>}
                    </section>

                    <p className="text-xs text-site-texto-3">Este documento é uma base operacional e deve ser revisado por assessoria jurídica antes da abertura pública do serviço.</p>
                </div>
            </article>
        </LandingLayout>
    );
}
