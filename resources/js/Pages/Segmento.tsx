import { Head } from '@inertiajs/react';
import LandingLayout from '@/Layouts/LandingLayout';
import Botao from '@/Components/Landing/Botao';
import CelularWhatsApp from '@/Components/Landing/CelularWhatsApp';
import Icone from '@/Components/Landing/Icone';
import Perguntas from '@/Components/Landing/Perguntas';
import Secao, { Cartao, TituloSecao } from '@/Components/Landing/Secao';
import { comDias } from '@/conteudo/landing/geral';
import { SEGMENTOS, SEGMENTO_PADRAO, TITULOS_SECOES as T } from '@/conteudo/landing/segmentos';
import { TipoServico } from '@/types';

/*
 * Página de venda de um ramo (/para/{segmento}). Os textos de cada ramo
 * ficam em conteudo/landing/segmentos.ts; aqui só a ordem das seções.
 */

interface Props {
    segmento: string;
    tipoServico: TipoServico;
    trialDias: number;
}

export default function Segmento({ segmento, tipoServico, trialDias }: Props) {
    const c = SEGMENTOS[segmento] ?? SEGMENTOS[SEGMENTO_PADRAO];
    // O cadastro já abre com o tipo de negócio marcado.
    const cadastro = route('onboarding.step1', { tipo: tipoServico });
    const textoBotao = comDias(T.botaoPrincipal, trialDias);

    return (
        <LandingLayout barraCelular={{ href: cadastro, texto: textoBotao }}>
            <Head title={c.tituloPagina}>
                <meta name="description" content={c.subtitulo} />
            </Head>

            {/* Topo */}
            <section className="px-5 pb-14 pt-24 sm:px-6 sm:pt-32">
                <div className="mx-auto grid max-w-6xl items-center gap-10 lg:grid-cols-2">
                    <div>
                        <p className="mb-5 inline-flex items-center rounded-full border border-site-verde-claro/25 px-3.5 py-1.5 text-xs font-medium text-site-verde-claro">
                            {c.selo}
                        </p>
                        <h1 className="font-titulo text-[36px] leading-[1.08] text-site-texto sm:text-5xl">
                            {c.titulo[0]}
                            <span className="block text-site-verde-claro">{c.titulo[1]}</span>
                        </h1>
                        <p className="mt-5 max-w-md text-[17px] leading-relaxed text-site-texto-2">{c.subtitulo}</p>

                        <div className="mt-8 flex flex-col gap-3 sm:flex-row sm:items-center">
                            <Botao href={cadastro}>{textoBotao}</Botao>
                            <Botao href={route('precos')} variante="secundario">{T.botaoPrecos}</Botao>
                        </div>
                        <p className="mt-4 text-[13px] text-site-texto-3">{T.garantia}</p>
                    </div>

                    <CelularWhatsApp mensagens={c.conversa} />
                </div>
            </section>

            {/* Dores que o sistema resolve */}
            <Secao linhaEmCima>
                <TituloSecao>{T.dores}</TituloSecao>
                <div className="grid gap-4 md:grid-cols-3">
                    {c.dores.map(d => (
                        <Cartao key={d.titulo}>
                            <h3 className="text-[15px] font-semibold text-site-texto">{d.titulo}</h3>
                            <p className="mt-2 text-sm leading-relaxed text-site-texto-2">{d.texto}</p>
                        </Cartao>
                    ))}
                </div>
            </Secao>

            {/* Recursos */}
            <Secao>
                <TituloSecao>{T.recursos}</TituloSecao>
                <ul className="grid gap-x-10 gap-y-6 sm:grid-cols-2">
                    {c.recursos.map(r => (
                        <li key={r.titulo} className="flex gap-3">
                            <Icone nome="check" tamanho={16} espessura={2.5} className="mt-1 shrink-0 text-site-verde-claro" />
                            <div>
                                <h3 className="text-[15px] font-semibold text-site-texto">{r.titulo}</h3>
                                <p className="mt-1 text-sm leading-relaxed text-site-texto-2">{r.texto}</p>
                            </div>
                        </li>
                    ))}
                </ul>
            </Secao>

            {/* Perguntas */}
            <Secao largura="estreita" linhaEmCima>
                <TituloSecao className="mb-8">{T.perguntas}</TituloSecao>
                <Perguntas itens={c.perguntas} />
            </Secao>

            {/* Chamada final */}
            <Secao largura="estreita" semEspacoEmCima>
                <div className="rounded-3xl border border-site-verde/30 bg-site-verde/[0.07] px-5 py-10 text-center sm:px-8 sm:py-12">
                    <h2 className="font-titulo text-[28px] leading-tight text-site-texto sm:text-3xl">{c.chamada}</h2>
                    <p className="mx-auto mt-3 max-w-md text-sm text-site-texto-2">{comDias(T.chamadaSubtitulo, trialDias)}</p>
                    <div className="mt-7">
                        <Botao href={cadastro}>{T.chamadaBotao}</Botao>
                    </div>
                </div>
            </Secao>
        </LandingLayout>
    );
}
