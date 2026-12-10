import { Head } from '@inertiajs/react';
import { useState } from 'react';
import { PageProps, PlanoPublico } from '@/types';
import LandingLayout from '@/Layouts/LandingLayout';
import Botao from '@/Components/Landing/Botao';
import Icone from '@/Components/Landing/Icone';
import Perguntas from '@/Components/Landing/Perguntas';
import Secao, { TituloSecao } from '@/Components/Landing/Secao';
import { algumPlanoTemTaxa, formatarReais, formatarValor, textoLimiteBot, textoTaxaBot } from '@/lib/planos';
import { CARTAO, RODAPE_PRECOS, TITULO_ABA, TOPO, perguntasDePrecos } from '@/conteudo/landing/precos';

/*
 * Página de preços (/precos). Valores vêm do servidor (PlanoCatalogo);
 * textos fixos ficam em conteudo/landing/precos.ts.
 */

interface Props extends PageProps {
    planos: Record<string, PlanoPublico>;
    trialDias: number;
    mesesPagosNoAnual: number;
    valorMinimoCobranca: number;
}

export default function Precos({ planos, trialDias, mesesPagosNoAnual, valorMinimoCobranca }: Props) {
    const [anual, setAnual] = useState(false);
    const temTaxa = algumPlanoTemTaxa(planos);
    const mesesGratis = 12 - mesesPagosNoAnual;
    const cadastro = route('onboarding.step1');

    return (
        <LandingLayout paginaAtual="precos">
            <Head title={TITULO_ABA} />

            {/* Topo + escolha mensal/anual */}
            <section className="px-5 pb-4 pt-24 text-center sm:px-6 sm:pt-32">
                <h1 className="font-titulo mx-auto max-w-2xl text-[34px] leading-tight text-site-texto sm:text-5xl sm:leading-none">
                    {TOPO.titulo(temTaxa)}
                </h1>
                <p className="mx-auto mt-4 max-w-md text-base text-site-texto-2">{TOPO.subtitulo(temTaxa)}</p>

                <div
                    role="group"
                    aria-label="Forma de pagamento"
                    className="mt-8 inline-flex items-center gap-1 rounded-full border border-site-borda-forte bg-site-superficie-2 p-1"
                >
                    <BotaoPeriodo ativo={!anual} aoEscolher={() => setAnual(false)}>Mensal</BotaoPeriodo>
                    <BotaoPeriodo ativo={anual} aoEscolher={() => setAnual(true)}>
                        Anual
                        <span className={`rounded-full px-2 py-0.5 text-[10px] font-semibold ${anual ? 'bg-site-tinta/15' : 'bg-site-verde-claro/15 text-site-verde-claro'}`}>
                            {mesesGratis} {mesesGratis === 1 ? 'mês grátis' : 'meses grátis'}
                        </span>
                    </BotaoPeriodo>
                </div>
            </section>

            {/* Cartões dos planos. No celular o plano em destaque vem primeiro. */}
            <section className="px-4 py-10 sm:px-6 sm:py-12">
                <div className="anim-list mx-auto grid max-w-4xl gap-5 md:grid-cols-3 md:gap-4">
                    {Object.entries(planos).map(([slug, plano]) => (
                        <CartaoPlano key={slug} plano={plano} anual={anual} href={cadastro} />
                    ))}
                </div>

                <div className="mx-auto mt-8 max-w-4xl rounded-2xl border border-site-borda bg-site-superficie p-5 text-center sm:p-6">
                    <p className="text-sm font-semibold text-site-texto">
                        {temTaxa
                            ? 'Mensalidade fixa + taxa só pelos agendamentos que o bot marca.'
                            : 'O valor exibido é o valor da sua assinatura.'}
                    </p>
                    <p className="mt-1.5 text-xs leading-relaxed text-site-texto-3">
                        {temTaxa
                            ? `A taxa soma os agendamentos do bot no mês (reservas pelo painel e cancelados não contam) e é cobrada via Pix no início do mês seguinte. Meses abaixo de ${formatarReais(valorMinimoCobranca)} não são cobrados. `
                            : 'Sem taxa por agendamento. '}
                        No anual, você paga {mesesPagosNoAnual} mensalidades e recebe 12 meses de acesso.
                    </p>
                </div>

                <p className="mx-auto mt-6 max-w-4xl text-center text-xs text-site-texto-3">
                    Todos os planos incluem {trialDias} dias de trial gratuito · Sem cartão de crédito · Cancele quando quiser
                </p>
            </section>

            {/* Perguntas */}
            <Secao largura="estreita" linhaEmCima>
                <TituloSecao centralizado className="mb-8 sm:mb-10">{RODAPE_PRECOS.tituloPerguntas}</TituloSecao>
                <Perguntas itens={perguntasDePrecos(planos, trialDias, mesesPagosNoAnual, valorMinimoCobranca)} />

                <div className="mt-12 text-center sm:mt-14">
                    <p className="mb-4 text-sm text-site-texto-2">{RODAPE_PRECOS.duvida}</p>
                    <Botao href={cadastro} tamanho="md">{RODAPE_PRECOS.botao}</Botao>
                </div>
            </Secao>
        </LandingLayout>
    );
}

function BotaoPeriodo({ ativo, aoEscolher, children }: { ativo: boolean; aoEscolher: () => void; children: React.ReactNode }) {
    return (
        <button
            type="button"
            onClick={aoEscolher}
            aria-pressed={ativo}
            className={`flex min-h-11 items-center gap-2 rounded-full px-4 text-[13px] font-medium transition-all sm:px-5 ${
                ativo ? 'bg-site-verde text-site-tinta' : 'text-site-texto-3 hover:text-site-texto'
            }`}
        >
            {children}
        </button>
    );
}

function CartaoPlano({ plano, anual, href }: { plano: PlanoPublico; anual: boolean; href: string }) {
    return (
        <div
            className={`relative flex flex-col rounded-2xl border-[1.5px] p-5 sm:p-6 ${
                plano.destaque ? 'order-first border-site-verde/60 bg-site-verde/[0.07] md:order-none' : 'border-site-borda bg-site-superficie'
            }`}
        >
            {plano.destaque && (
                <span className="absolute -top-3 left-1/2 -translate-x-1/2 whitespace-nowrap rounded-full bg-site-verde px-3.5 py-1 text-[11px] font-semibold text-site-tinta">
                    {CARTAO.selo}
                </span>
            )}

            <h2 className="text-base font-semibold text-site-texto">{plano.nome}</h2>
            <p className="mt-0.5 text-xs text-site-texto-3">{plano.descricao}</p>

            <div className="mt-5 flex items-baseline gap-1">
                <span className="text-[13px] font-medium text-site-texto-3">R$</span>
                <span className="font-titulo text-4xl leading-none text-site-texto">
                    {formatarValor(anual ? plano.valor_anual : plano.valor)}
                </span>
                <span className="text-sm text-site-texto-3">/{anual ? 'ano' : 'mês'}</span>
            </div>
            {anual && (
                <p className="mt-1 text-[11px] text-site-verde-claro">economia de {formatarReais(plano.economia_anual)}/ano</p>
            )}

            <div className="mb-5 mt-4 rounded-lg border border-site-borda bg-site-superficie-2 px-3 py-2 text-center">
                <span className="text-xs font-semibold text-site-verde-claro">{textoLimiteBot(plano)}</span>
                <span className="mt-0.5 block text-[11px] text-site-texto-2">{textoTaxaBot(plano)}</span>
            </div>

            <ul className="mb-7 flex-1 space-y-2.5 border-t border-site-borda pt-5">
                {plano.features.map(f => (
                    <li key={f} className="flex items-start gap-2.5 text-[13px] text-site-texto-2">
                        <Icone nome="check" tamanho={13} espessura={2.5} className="mt-0.5 shrink-0 text-site-verde-claro" />
                        {f}
                    </li>
                ))}
                {plano.nao_inclui.map(f => (
                    <li key={f} className="flex items-start gap-2.5 text-[13px] text-site-texto-3 line-through decoration-site-texto-3/40">
                        <span className="w-[13px] shrink-0 text-center" aria-hidden="true">—</span>
                        <span><span className="sr-only">Não inclui: </span>{f}</span>
                    </li>
                ))}
            </ul>

            <Botao href={href} tamanho="md" variante={plano.destaque ? 'principal' : 'secundario'} className="sm:w-full">
                {CARTAO.botao}
            </Botao>
        </div>
    );
}
