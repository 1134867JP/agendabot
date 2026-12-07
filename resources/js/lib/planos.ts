import { PlanoPublico } from '@/types';

/** Valores e textos de plano montados só com o que o backend envia (config/plans.php). */

export function formatarReais(valor: number): string {
    return valor.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
}

/** Número sem o "R$", para quando o símbolo é desenhado à parte. */
export function formatarValor(valor: number): string {
    return valor.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

export function textoLimiteBot(plano: PlanoPublico): string {
    return plano.limite_bot_mes === null
        ? 'Agendamentos via bot ilimitados'
        : `Até ${plano.limite_bot_mes} agendamentos via bot/mês`;
}

export function textoTaxaBot(plano: PlanoPublico): string {
    return plano.taxa_agendamento_bot > 0
        ? `+ ${formatarReais(plano.taxa_agendamento_bot)} por agendamento feito pelo bot`
        : 'sem cobrança por agendamento';
}

export function algumPlanoTemTaxa(planos: Record<string, PlanoPublico>): boolean {
    return Object.values(planos).some(p => p.taxa_agendamento_bot > 0);
}

/** Ex.: "R$ 0,40 no Starter, R$ 0,30 no Pro e R$ 0,20 no Business". */
export function listaTaxas(planos: Record<string, PlanoPublico>): string {
    const itens = Object.values(planos).map(p =>
        p.taxa_agendamento_bot > 0 ? `${formatarReais(p.taxa_agendamento_bot)} no ${p.nome}` : `nada no ${p.nome}`,
    );

    return itens.length > 1 ? `${itens.slice(0, -1).join(', ')} e ${itens[itens.length - 1]}` : itens.join('');
}
