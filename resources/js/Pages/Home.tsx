import { Head, Link } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import LandingLayout from '@/Layouts/LandingLayout';
import Botao from '@/Components/Landing/Botao';
import CelularWhatsApp from '@/Components/Landing/CelularWhatsApp';
import Garantias from '@/Components/Landing/Garantias';
import Icone from '@/Components/Landing/Icone';
import Secao, { Cartao, TituloSecao } from '@/Components/Landing/Secao';
import { comDias } from '@/conteudo/landing/geral';
import {
    AVISOS_FLUTUANTES,
    CHAMADA_FINAL,
    COMO_FUNCIONA,
    CONVERSA_EXEMPLO,
    FUNCIONALIDADES,
    NUMEROS,
    PARA_QUEM,
    TITULO_ABA,
    TOPO,
} from '@/conteudo/landing/home';

/*
 * Página inicial (/). Só monta as seções na ordem; os textos ficam em
 * conteudo/landing/home.ts. Para trocar a ordem, mova o bloco inteiro.
 */

interface Props {
    trialDias: number;
}

export default function Home({ trialDias }: Props) {
    const cadastro = route('onboarding.step1');

    return (
        <LandingLayout paginaAtual="home" barraCelular={{ href: cadastro, texto: comDias(TOPO.botaoPrincipal, trialDias) }}>
            <Head title={TITULO_ABA} />

            <Topo trialDias={trialDias} cadastro={cadastro} />
            <Numeros trialDias={trialDias} />
            <ComoFunciona />
            <ParaQuem />
            <Funcionalidades />
            <ChamadaFinal trialDias={trialDias} cadastro={cadastro} />
        </LandingLayout>
    );
}

// ── Topo: título, botões e celular com a conversa ─────────────────────────────
function Topo({ trialDias, cadastro }: { trialDias: number; cadastro: string }) {
    return (
        <section className="px-5 pb-14 pt-24 sm:px-6 sm:pt-32 lg:flex lg:min-h-svh lg:items-center lg:pb-20">
            <div className="mx-auto grid max-w-6xl items-center gap-10 lg:grid-cols-2 lg:gap-12">
                <div>
                    <h1 className="font-titulo text-[38px] leading-[1.04] text-site-texto sm:text-5xl lg:text-[60px]">
                        {TOPO.titulo}
                    </h1>
                    <p className="mt-5 max-w-md text-[17px] leading-relaxed text-site-texto-2 sm:mt-6">
                        {TOPO.subtitulo}
                    </p>

                    <div className="mt-8 flex flex-col gap-3 sm:flex-row sm:items-center">
                        <Botao href={cadastro}>{comDias(TOPO.botaoPrincipal, trialDias)}</Botao>
                        <Botao href="#como-funciona" ancora variante="secundario">
                            {TOPO.botaoSecundario}
                        </Botao>
                    </div>

                    <div className="mt-5">
                        <Garantias />
                    </div>
                </div>

                <div className="flex justify-center lg:justify-end">
                    <div className="relative w-full max-w-[17.5rem] sm:max-w-none sm:px-14 sm:py-10">
                        <CelularWhatsApp
                            animado
                            contato={CONVERSA_EXEMPLO.contato}
                            mensagens={CONVERSA_EXEMPLO.mensagens}
                            className="sm:w-[17.5rem]"
                        />
                        <AvisosFlutuantes />
                    </div>
                </div>
            </div>
        </section>
    );
}

/** Cartõezinhos ao lado do celular. Só a partir de 640px: no celular atrapalham a leitura. */
function AvisosFlutuantes() {
    const [mostrar, setMostrar] = useState(false);

    useEffect(() => {
        const t = setTimeout(() => setMostrar(true), 1800);
        return () => clearTimeout(t);
    }, []);

    if (!mostrar) return null;

    return (
        <>
            {AVISOS_FLUTUANTES.map((a, i) => (
                <div
                    key={a.titulo}
                    aria-hidden="true"
                    className={`site-aviso absolute hidden rounded-2xl border border-white/10 bg-[rgba(31,38,36,0.94)] px-3.5 py-2.5 shadow-xl backdrop-blur-md sm:block ${a.posicao}`}
                    style={{ animationDelay: `${i * 0.2}s` }}
                >
                    <p className="text-[11px] font-semibold leading-tight text-white">{a.titulo}</p>
                    <p className="text-[10px] leading-tight text-site-texto-3">{a.detalhe}</p>
                </div>
            ))}
        </>
    );
}

// ── Faixa de números ─────────────────────────────────────────────────────────
function Numeros({ trialDias }: { trialDias: number }) {
    return (
        <div className="border-y border-site-borda bg-white/[0.025]">
            <dl className="mx-auto grid max-w-4xl grid-cols-2 gap-x-4 gap-y-6 px-5 py-8 sm:grid-cols-4 sm:px-6">
                {NUMEROS.map(n => (
                    <div key={n.rotulo} className="flex flex-col-reverse items-center gap-0.5 text-center">
                        <dt className="text-xs text-site-texto-3">{n.rotulo}</dt>
                        <dd className="font-titulo text-2xl text-site-texto">{comDias(n.valor, trialDias)}</dd>
                    </div>
                ))}
            </dl>
        </div>
    );
}

// ── Como funciona: 3 passos ──────────────────────────────────────────────────
function ComoFunciona() {
    return (
        <Secao id="como-funciona">
            <TituloSecao centralizado>{COMO_FUNCIONA.titulo}</TituloSecao>

            <ol className="mx-auto grid max-w-3xl gap-8 md:grid-cols-3">
                {COMO_FUNCIONA.passos.map((passo, i) => (
                    <li key={passo.titulo} className="flex gap-4 border-t border-site-borda-forte pt-5 md:block">
                        <span className="font-titulo block w-8 shrink-0 text-[28px] leading-none text-site-verde md:w-auto">
                            {i + 1}
                        </span>
                        <div>
                            <h3 className="text-base font-semibold text-site-texto md:mt-4">{passo.titulo}</h3>
                            <p className="mt-1.5 text-sm leading-relaxed text-site-texto-2">{passo.texto}</p>
                        </div>
                    </li>
                ))}
            </ol>
        </Secao>
    );
}

// ── Para quem: ramos com página própria + faixa de tipos de negócio ──────────
function ParaQuem() {
    // Duas cópias seguidas: a animação rola metade e recomeça sem "pulo".
    const faixa = [...PARA_QUEM.tiposDeNegocio, ...PARA_QUEM.tiposDeNegocio];

    return (
        <Secao id="para-quem" linhaEmCima>
            <TituloSecao subtitulo={PARA_QUEM.subtitulo}>{PARA_QUEM.titulo}</TituloSecao>

            <ul className="overflow-hidden rounded-2xl border border-site-borda">
                {PARA_QUEM.segmentos.map(s => (
                    <li key={s.slug} className="border-t border-site-borda first:border-t-0">
                        <Link
                            href={route('landing.segmento', { segmento: s.slug })}
                            className="group flex items-center gap-4 bg-site-superficie px-5 py-5 transition-colors hover:bg-site-verde/5 sm:px-6"
                        >
                            <div className="min-w-0 flex-1 sm:flex sm:items-center sm:gap-6">
                                <h3 className="text-[15px] font-semibold text-site-texto sm:w-48 sm:shrink-0">{s.titulo}</h3>
                                <p className="mt-1 text-sm leading-relaxed text-site-texto-3 sm:mt-0">{s.texto}</p>
                            </div>
                            <Icone
                                nome="seta"
                                tamanho={18}
                                className="shrink-0 text-site-texto-3 transition-transform group-hover:translate-x-0.5 group-hover:text-site-verde"
                            />
                        </Link>
                    </li>
                ))}
            </ul>

            <div className="site-faixa mt-10 overflow-hidden" aria-hidden="true">
                <div className="marquee-track flex w-max gap-2.5">
                    {faixa.map((item, i) => (
                        <span
                            key={i}
                            className="flex-none whitespace-nowrap rounded-full border border-site-borda bg-site-superficie px-3.5 py-1.5 text-xs font-medium text-site-texto-3"
                        >
                            {item}
                        </span>
                    ))}
                </div>
            </div>
        </Secao>
    );
}

// ── Funcionalidades: 3 cartões ───────────────────────────────────────────────
function Funcionalidades() {
    return (
        <Secao id="funcionalidades">
            <TituloSecao centralizado>{FUNCIONALIDADES.titulo}</TituloSecao>

            <div className="grid gap-4 md:grid-cols-3">
                {FUNCIONALIDADES.itens.map(f => (
                    <Cartao key={f.titulo} className="transition-colors hover:border-site-verde/30">
                        <Icone nome={f.icone} tamanho={22} espessura={1.6} className="mb-4 text-site-verde" />
                        <h3 className="text-[15px] font-semibold leading-snug text-site-texto">{f.titulo}</h3>
                        <p className="mt-2 text-sm leading-relaxed text-site-texto-2">{f.texto}</p>
                    </Cartao>
                ))}
            </div>
        </Secao>
    );
}

// ── Chamada final ────────────────────────────────────────────────────────────
function ChamadaFinal({ trialDias, cadastro }: { trialDias: number; cadastro: string }) {
    return (
        <Secao largura="estreita" linhaEmCima className="text-center">
            <h2 className="font-titulo text-[32px] leading-tight text-site-texto sm:text-5xl sm:leading-none">
                {CHAMADA_FINAL.titulo}
            </h2>
            <p className="mb-8 mt-4 text-base text-site-texto-2 sm:mb-10">{comDias(CHAMADA_FINAL.subtitulo, trialDias)}</p>
            <Botao href={cadastro}>{CHAMADA_FINAL.botao}</Botao>
            <div className="mt-6">
                <Garantias centralizado itens={CHAMADA_FINAL.garantias.map(g => comDias(g, trialDias))} />
            </div>
        </Secao>
    );
}
