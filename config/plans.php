<?php

/*
|--------------------------------------------------------------------------
| Planos do Agendabot — fonte única de preços e limites
|--------------------------------------------------------------------------
|
| Tudo o que o dono vê ou paga sai daqui (via App\Support\PlanoCatalogo):
| página de preços, onboarding, renovação, assinatura no Asaas, taxa gravada
| no estabelecimento ao assinar/trocar de plano e a cobrança mensal da taxa.
|
| - valor: mensalidade em R$. O plano anual cobra 10 mensalidades por 12 meses.
| - taxa_agendamento_bot: R$ cobrados por agendamento feito pelo bot no
|   WhatsApp (não cancelado). Reservas manuais pelo painel não pagam taxa.
|   Use 0 para um plano sem taxa: as telas deixam de mostrar a taxa e nenhuma
|   cobrança é gerada.
| - profissionais / limite_bot_mes / retencao_mensagens_dias: null = ilimitado.
| - features: itens fixos do plano, sem números. Profissionais e histórico
|   são montados a partir dos campos acima; limite do bot e taxa aparecem em
|   destaque nas telas. Assim nenhum número fica duplicado em texto.
|
*/

return [
    'starter' => [
        'nome' => 'Starter',
        'valor' => 49.90,
        'taxa_agendamento_bot' => 0.40,
        'profissionais' => 3,
        'limite_bot_mes' => 100,  // bot pausa ao atingir
        'retencao_mensagens_dias' => 30,
        'relatorios_avancados' => false,
        'descricao' => 'Perfeito para começar',
        'destaque' => false,
        'features' => [
            'Bot WhatsApp com IA',
            'Agenda visual',
            'Reserva manual pelo painel (grátis)',
        ],
        'nao_inclui' => [
            'Relatórios avançados',
            'Suporte prioritário',
        ],
    ],
    'pro' => [
        'nome' => 'Pro',
        'valor' => 99.90,
        'taxa_agendamento_bot' => 0.30,
        'profissionais' => 10,
        'limite_bot_mes' => 350,
        'retencao_mensagens_dias' => 90,
        'relatorios_avancados' => true,
        'descricao' => 'Para negócios em crescimento',
        'destaque' => true,
        'features' => [
            'Bot WhatsApp com IA',
            'Agenda visual',
            'Reserva manual pelo painel (grátis)',
            'Relatórios avançados',
            'Suporte prioritário',
        ],
        'nao_inclui' => [],
    ],
    'business' => [
        'nome' => 'Business',
        'valor' => 179.90,
        'taxa_agendamento_bot' => 0.20,
        'profissionais' => null,
        'limite_bot_mes' => null,  // ilimitado
        'retencao_mensagens_dias' => null,
        'relatorios_avancados' => true,
        'descricao' => 'Para operações de alto volume',
        'destaque' => false,
        'features' => [
            'Bot WhatsApp com IA',
            'Agenda visual',
            'Reserva manual pelo painel (grátis)',
            'Relatórios avançados',
            'Suporte prioritário via chat',
        ],
        'nao_inclui' => [],
    ],
];
