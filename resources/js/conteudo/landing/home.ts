/**
 * Textos da página inicial (/), na ordem em que aparecem na tela.
 * Para mudar uma frase, mude aqui; o layout fica em Pages/Home.tsx.
 *
 * `{dias}` vira os dias de teste grátis configurados no servidor
 * (PlanoCatalogo::diasTrial), para o número nunca ficar desatualizado.
 */
import type { NomeIcone } from '@/Components/Landing/Icone';
import type { MensagemZap } from '@/Components/Landing/CelularWhatsApp';

export const TITULO_ABA = 'Agendabot — Agendamento automático via WhatsApp';

export const TOPO = {
    titulo: 'Seu WhatsApp agenda enquanto você trabalha.',
    subtitulo:
        'O cliente manda mensagem, o bot mostra os horários livres e confirma. Você só abre o caderno e vê quem vem.',
    botaoPrincipal: 'Testar {dias} dias grátis',
    botaoSecundario: 'Ver como funciona',
};

/** Conversa animada no celular do topo. */
export const CONVERSA_EXEMPLO = {
    contato: 'Barbearia do João',
    mensagens: [
        { de: 'cliente', texto: 'Oi! Quero marcar um horário com o João pra amanhã' },
        { de: 'bot', texto: 'Olá! Aqui estão os horários disponíveis amanhã:\n\n09:00 · 09:30 · 10:00 · 14:00 · 16:30' },
        { de: 'cliente', texto: '10h ta bom' },
        { de: 'bot', texto: 'Horário confirmado.\nBarbeiro João — amanhã às 10:00\n\nAté lá!' },
    ] satisfies MensagemZap[],
};

/** Avisos que aparecem ao lado do celular (só em tela grande). */
export const AVISOS_FLUTUANTES = [
    { titulo: 'Novo agendamento', detalhe: 'Kauê — amanhã às 10:00', posicao: 'top-2 right-0' },
    { titulo: '14 reservas confirmadas', detalhe: 'hoje via WhatsApp', posicao: 'bottom-10 left-0' },
    { titulo: 'Cliente respondeu', detalhe: 'às 15h fica ótimo', posicao: 'top-1/2 right-0' },
];

/** Faixa de números logo abaixo do topo. */
export const NUMEROS = [
    { valor: '{dias} dias', rotulo: 'trial sem cartão' },
    { valor: '5 min', rotulo: 'para configurar' },
    { valor: '24 h', rotulo: 'atendimento automático' },
    { valor: '0', rotulo: 'planilhas necessárias' },
];

export const COMO_FUNCIONA = {
    titulo: 'Pronto para receber agendamentos em menos de uma tarde.',
    passos: [
        {
            titulo: 'Conecte seu WhatsApp',
            texto: 'No painel, escaneie o QR Code ou digite um código no próprio celular. Leva uns 2 minutos.',
        },
        {
            titulo: 'Cadastre seus profissionais',
            texto: 'Adicione quem atende, os serviços e os horários disponíveis. Simples assim.',
        },
        {
            titulo: 'Clientes agendam sozinhos',
            texto: 'O bot conversa, entende e confirma automaticamente. Você só aparece no final.',
        },
    ],
};

/** Cada `slug` precisa existir em conteudo/landing/segmentos.ts e em app/Support/SegmentosLanding.php. */
export const PARA_QUEM = {
    titulo: 'Qualquer negócio que agenda.',
    subtitulo: 'Se o seu cliente precisa de horário, o Agendabot resolve.',
    segmentos: [
        { slug: 'barbearias', titulo: 'Barbearias e salões', texto: 'Gerencie seus barbeiros, coloristas e horários — tudo sem planilha.' },
        { slug: 'quadras', titulo: 'Quadras esportivas', texto: 'Futsal, beach tennis, padel — reservas automáticas 24h por dia.' },
        { slug: 'clinicas', titulo: 'Clínicas e consultórios', texto: 'Dentistas, psicólogos, fisioterapeutas: confirmação automática de consultas.' },
        { slug: 'esteticas', titulo: 'Estéticas e spas', texto: 'Manicures, depilação, massagens — agendadas pelo WhatsApp sem te interromper.' },
    ],
    /** Etiquetas da faixa que rola sozinha. */
    tiposDeNegocio: [
        'Barbearias', 'Salões', 'Clínicas odontológicas', 'Quadras de futsal',
        'Beach tennis', 'Padel', 'Psicólogos', 'Fisioterapeutas',
        'Manicures', 'Depilação', 'Massagem', 'Pilates', 'Personal trainer',
        'Tatuagem', 'Nutricionistas', 'Esteticistas',
    ],
};

export const FUNCIONALIDADES = {
    titulo: 'Tudo o que você precisa, nada do que não precisa.',
    itens: [
        {
            icone: 'conversa',
            titulo: 'Conversa natural no WhatsApp',
            texto: 'O cliente conversa normalmente e recebe horários disponíveis, confirmação e lembretes no mesmo canal.',
        },
        {
            icone: 'calendario',
            titulo: 'Agenda visual completa',
            texto: 'Veja todos os horários do dia em uma grade clara. Crie reservas manuais em segundos quando o cliente ligar.',
        },
        {
            icone: 'pessoas',
            titulo: 'Atendimento humano quando precisar',
            texto: 'Assuma a conversa com um clique. O bot reconhece quando passar para você e avisa na hora.',
        },
    ] satisfies { icone: NomeIcone; titulo: string; texto: string }[],
};

export const CHAMADA_FINAL = {
    titulo: 'Chega de anotar horário no bloco de notas.',
    subtitulo: '{dias} dias gratuitos. Sem cartão. Cancele quando quiser.',
    botao: 'Criar minha conta grátis',
    /** Frases com ✓ embaixo do botão. */
    garantias: ['Sem cartão de crédito', 'Setup em 5 minutos', '{dias} dias grátis'],
};
