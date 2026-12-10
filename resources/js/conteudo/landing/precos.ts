/**
 * Textos da página de preços (/precos).
 *
 * Valores, limites e taxas NÃO ficam aqui: vêm do servidor
 * (app/Support/PlanoCatalogo.php e config/plans.php), para o site nunca
 * mostrar um preço diferente do cobrado.
 */
import type { PlanoPublico } from '@/types';
import { algumPlanoTemTaxa, formatarReais, listaTaxas } from '@/lib/planos';

export const TITULO_ABA = 'Planos — Agendabot';

export const TOPO = {
    titulo: (temTaxa: boolean) => `Um preço claro, ${temTaxa ? 'tudo à vista.' : 'sem taxas escondidas.'}`,
    subtitulo: (temTaxa: boolean) =>
        temTaxa
            ? 'Mensalidade fixa mais uma pequena taxa só pelos agendamentos que o bot marca. Escolha entre pagamento mensal ou anual.'
            : 'Mensalidade fixa, sem cobrança por agendamento. Escolha entre pagamento mensal ou anual.',
};

export const CARTAO = {
    selo: 'Mais popular',
    botao: 'Começar grátis',
};

export const RODAPE_PRECOS = {
    tituloPerguntas: 'Perguntas frequentes',
    duvida: 'Ainda tem dúvidas? Fale com a gente.',
    botao: 'Criar conta grátis',
};

export function perguntasDePrecos(planos: Record<string, PlanoPublico>, trialDias: number, mesesPagosNoAnual: number, valorMinimoCobranca: number) {
    const temTaxa = algumPlanoTemTaxa(planos);

    return [
        {
            titulo: 'Existe taxa por agendamento?',
            texto: temTaxa
                ? `Sim, só nos agendamentos que o bot marca pelo WhatsApp: ${listaTaxas(planos)}. Reservas que você faz pelo painel e agendamentos cancelados não pagam. O total do mês é cobrado via Pix no início do mês seguinte; meses abaixo de ${formatarReais(valorMinimoCobranca)} não são cobrados e, durante o teste grátis, nada é cobrado.`
                : 'Não. O valor do plano é fixo e os agendamentos incluídos não geram cobranças adicionais.',
        },
        {
            titulo: 'Quais formas de pagamento são aceitas?',
            texto: `Você pode pagar com cartão de crédito, com renovação automática, ou via Pix. No plano anual, paga o equivalente a ${mesesPagosNoAnual} meses e usa por 12.`,
        },
        {
            titulo: 'O que acontece quando atinjo o limite de agendamentos?',
            texto: 'Você recebe um aviso antes de atingir o limite e pode fazer upgrade pelo painel. Seus agendamentos existentes continuam disponíveis.',
        },
        {
            titulo: 'Preciso de cartão de crédito para o trial?',
            texto: `Não. Você usa o sistema por ${trialDias} dias e escolhe a forma de pagamento somente quando decidir ativar a assinatura.`,
        },
        {
            titulo: 'Posso cancelar a qualquer momento?',
            texto: 'Sim, sem multa ou fidelidade. O cancelamento pode ser feito diretamente pelo painel.',
        },
        {
            titulo: 'Como funciona o WhatsApp?',
            texto: 'Você conecta o seu próprio número de WhatsApp Business. O Agendabot cria uma instância dedicada para seu número — nenhum software extra para instalar.',
        },
        {
            titulo: 'O bot funciona fora do horário comercial?',
            texto: 'Sim. O bot atende e agenda 24 horas por dia, 7 dias por semana — exatamente para isso ele existe.',
        },
    ];
}
