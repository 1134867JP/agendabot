/**
 * Páginas de venda por ramo: /para/clinicas, /para/barbearias...
 *
 * Para criar um ramo novo:
 * 1. copie um bloco abaixo e troque a chave (vira o endereço /para/{chave});
 * 2. registre a mesma chave em app/Support/SegmentosLanding.php (é lá que o
 *    servidor libera o endereço e monta a prévia do link no WhatsApp/Google);
 * 3. se quiser, adicione o ramo na lista "Para quem" de conteudo/landing/home.ts.
 */
import type { MensagemZap } from '@/Components/Landing/CelularWhatsApp';

type Item = { titulo: string; texto: string };

export interface ConteudoSegmento {
    /** Título da aba do navegador. */
    tituloPagina: string;
    /** Etiqueta pequena acima do título. */
    selo: string;
    /** Título grande: a segunda parte fica verde. */
    titulo: [string, string];
    subtitulo: string;
    /** Conversa de exemplo no celular. */
    conversa: MensagemZap[];
    /** "O que deixa de dar dor de cabeça" */
    dores: Item[];
    /** "Tudo num lugar só" */
    recursos: Item[];
    perguntas: Item[];
    /** Título da caixa verde do final. */
    chamada: string;
}

/** Títulos das seções, iguais para todos os ramos. */
export const TITULOS_SECOES = {
    dores: 'O que deixa de dar dor de cabeça',
    recursos: 'Tudo num lugar só',
    perguntas: 'Perguntas comuns',
    botaoPrincipal: 'Testar {dias} dias grátis',
    botaoPrecos: 'Ver preços',
    garantia: 'Sem cartão para começar. Cancele quando quiser.',
    chamadaSubtitulo: '{dias} dias para testar com seus clientes de verdade. Sem cartão.',
    chamadaBotao: 'Começar agora',
};

/** Ramo usado se a chave não existir (não deveria acontecer: o servidor dá 404). */
export const SEGMENTO_PADRAO = 'clinicas';

export const SEGMENTOS: Record<string, ConteudoSegmento> = {
    clinicas: {
        tituloPagina: 'Agendamento de consultas pelo WhatsApp para clínicas e consultórios',
        selo: 'Para clínicas, consultórios e fisioterapia',
        titulo: ['Sua recepção no WhatsApp,', 'funcionando 24 horas.'],
        subtitulo:
            'O paciente marca, remarca e confirma a consulta sozinho pelo WhatsApp. Você atende sem parar a sessão para responder mensagem.',
        conversa: [
            { de: 'cliente', texto: 'Oi, queria marcar uma sessão de fisio pra quinta' },
            { de: 'bot', texto: 'Claro! Na quinta tenho 08:00, 10:30 e 17:00 com a Dra. Ana. Qual fica melhor?' },
            { de: 'cliente', texto: '17h' },
            { de: 'bot', texto: 'Pronto, quinta às 17:00 com a Dra. Ana. Te mando um lembrete na véspera.' },
        ],
        dores: [
            { titulo: 'Paciente que esquece e não aparece', texto: 'Lembrete automático na véspera, com pedido de confirmação. Quem não pode ir avisa e libera o horário.' },
            { titulo: 'Mensagem chegando no meio do atendimento', texto: 'O robô responde na hora com os horários livres. Você só olha o celular entre um paciente e outro.' },
            { titulo: 'Horário vago que ninguém ocupa', texto: 'Quando alguém desmarca, a lista de espera é avisada e o horário volta a ser vendido.' },
        ],
        recursos: [
            { titulo: 'Agenda por profissional', texto: 'Cada fisioterapeuta, dentista ou psicólogo com seus horários, pausas e serviços.' },
            { titulo: 'Link de agendamento', texto: 'Uma página para colocar na bio do Instagram e no Google, além do WhatsApp.' },
            { titulo: 'Você assume quando quiser', texto: 'Dúvida sobre convênio ou laudo? Você responde a conversa e o robô espera.' },
            { titulo: 'Retorno e avaliação', texto: 'Serviços com durações diferentes, como avaliação de 60 minutos e sessão de 50.' },
        ],
        perguntas: [
            { titulo: 'Preciso trocar meu número de WhatsApp?', texto: 'Não. Você conecta o número que os pacientes já usam, pelo celular, em poucos minutos.' },
            { titulo: 'E se o paciente perguntar algo que o robô não sabe?', texto: 'Ele avisa você e passa a conversa. Nada de resposta inventada sobre tratamento.' },
            { titulo: 'Serve para consultório de uma pessoa só?', texto: 'Sim. A maioria começa sozinha e adiciona outros profissionais depois.' },
        ],
        chamada: 'Configure sua clínica em poucos minutos',
    },
    barbearias: {
        tituloPagina: 'Agendamento pelo WhatsApp para barbearias',
        selo: 'Para barbearias e salões',
        titulo: ['Corte marcado pelo WhatsApp', 'sem largar a máquina.'],
        subtitulo:
            'O cliente escolhe o barbeiro e o horário pelo WhatsApp e recebe a confirmação na hora. Você continua cortando.',
        conversa: [
            { de: 'cliente', texto: 'Fala! Tem horário com o Léo hoje?' },
            { de: 'bot', texto: 'Tem sim! Hoje o Léo tem 15:00, 16:30 e 18:00. Corte, barba ou os dois?' },
            { de: 'cliente', texto: 'Corte e barba às 18h' },
            { de: 'bot', texto: 'Fechado: corte + barba hoje às 18:00 com o Léo. Até mais tarde!' },
        ],
        dores: [
            { titulo: 'Cliente mandando mensagem enquanto você corta', texto: 'O robô responde na hora e só te chama quando precisa de você.' },
            { titulo: 'Falta sem aviso', texto: 'Lembrete antes do horário. Quem não vem avisa, e a cadeira não fica parada.' },
            { titulo: 'Agenda no papel ou na cabeça', texto: 'Cada barbeiro com a sua agenda, visível no celular de todo mundo.' },
        ],
        recursos: [
            { titulo: 'Agenda por barbeiro', texto: 'Horários, folgas e serviços de cada um da equipe.' },
            { titulo: 'Link de agendamento', texto: 'Para a bio do Instagram: o cliente marca sem nem mandar mensagem.' },
            { titulo: 'Lista de espera', texto: 'Desmarcou? Quem estava esperando recebe o aviso do horário livre.' },
            { titulo: 'Você assume quando quiser', texto: 'Um clique e a conversa é sua. O robô espera.' },
        ],
        perguntas: [
            { titulo: 'Preciso trocar meu número de WhatsApp?', texto: 'Não. Você conecta o número da barbearia pelo próprio celular.' },
            { titulo: 'Funciona com vários barbeiros?', texto: 'Sim. O cliente escolhe com quem quer cortar, ou pega o primeiro livre.' },
            { titulo: 'O cliente percebe que é um robô?', texto: 'A conversa é natural, e você entra nela quando quiser.' },
        ],
        chamada: 'Configure sua barbearia em poucos minutos',
    },
    esteticas: {
        tituloPagina: 'Agendamento pelo WhatsApp para estética, manicure e spa',
        selo: 'Para estéticas, manicures e spas',
        titulo: ['Agenda cheia,', 'sem parar o atendimento.'],
        subtitulo:
            'A cliente marca o procedimento pelo WhatsApp, recebe lembrete e confirma. Você não precisa largar o que está fazendo.',
        conversa: [
            { de: 'cliente', texto: 'Oi! Tem horário pra pé e mão sábado?' },
            { de: 'bot', texto: 'Oi! Sábado tenho 09:00 e 13:30 para manicure + pedicure. Qual prefere?' },
            { de: 'cliente', texto: '9h' },
            { de: 'bot', texto: 'Marcado: sábado às 09:00. Te lembro na sexta, tá bom?' },
        ],
        dores: [
            { titulo: 'Mão ocupada, celular apitando', texto: 'O robô responde com os horários livres e confirma sozinho.' },
            { titulo: 'Cliente que some no dia', texto: 'Lembrete na véspera com pedido de confirmação.' },
            { titulo: 'Procedimentos com tempos diferentes', texto: 'Cada serviço com a sua duração, sem encavalar horário.' },
        ],
        recursos: [
            { titulo: 'Agenda por profissional', texto: 'Manicure, esteticista e massagista, cada uma com os seus horários.' },
            { titulo: 'Link de agendamento', texto: 'Para a bio do Instagram e para mandar no WhatsApp.' },
            { titulo: 'Lista de espera', texto: 'Horário desmarcado é oferecido para quem estava esperando.' },
            { titulo: 'Você assume quando quiser', texto: 'Dúvida sobre procedimento? Você responde e o robô espera.' },
        ],
        perguntas: [
            { titulo: 'Preciso trocar meu número de WhatsApp?', texto: 'Não. Você conecta o número que as clientes já conhecem.' },
            { titulo: 'Trabalho sozinha. Serve para mim?', texto: 'Sim. Você é a única profissional e pode adicionar outras depois.' },
            { titulo: 'Dá para colocar preço nos serviços?', texto: 'Sim. A cliente vê o serviço, a duração e o valor antes de marcar.' },
        ],
        chamada: 'Configure seu espaço em poucos minutos',
    },
    quadras: {
        tituloPagina: 'Reserva de quadras pelo WhatsApp: futsal, beach tennis e padel',
        selo: 'Para quadras e arenas',
        titulo: ['Quadra reservada pelo WhatsApp,', 'a qualquer hora.'],
        subtitulo:
            'O time pergunta, vê os horários livres e reserva sozinho, inclusive de madrugada. Você só confere a agenda.',
        conversa: [
            { de: 'cliente', texto: 'Boa noite, tem quadra de beach tennis amanhã às 19h?' },
            { de: 'bot', texto: 'Amanhã às 19:00 a Quadra 2 está livre. Quer reservar 1 hora?' },
            { de: 'cliente', texto: 'Quero' },
            { de: 'bot', texto: 'Reservado: Quadra 2, amanhã das 19:00 às 20:00. Bom jogo!' },
        ],
        dores: [
            { titulo: 'Pedido de reserva às 23h', texto: 'O robô responde na hora, mesmo com a arena fechada.' },
            { titulo: 'Duas pessoas no mesmo horário', texto: 'Cada quadra com a sua agenda. Horário ocupado não aparece.' },
            { titulo: 'Reserva que não aparece', texto: 'Lembrete antes do jogo, com confirmação.' },
        ],
        recursos: [
            { titulo: 'Agenda por quadra', texto: 'Futsal, society, beach tennis e padel, cada uma com seus horários.' },
            { titulo: 'Link de reserva', texto: 'Para a bio do Instagram e o grupo dos jogadores.' },
            { titulo: 'Lista de espera', texto: 'Alguém desmarcou? Quem estava esperando é avisado.' },
            { titulo: 'Você assume quando quiser', texto: 'Pergunta sobre mensalista ou evento? Você responde.' },
        ],
        perguntas: [
            { titulo: 'Preciso trocar meu número de WhatsApp?', texto: 'Não. Você conecta o número da arena pelo celular.' },
            { titulo: 'Tenho várias quadras. Funciona?', texto: 'Sim. Cada quadra tem a sua agenda e o cliente escolhe.' },
            { titulo: 'Posso bloquear horário de mensalista?', texto: 'Sim. Você marca pelo painel e o horário some para os outros.' },
        ],
        chamada: 'Configure sua arena em poucos minutos',
    },
};
