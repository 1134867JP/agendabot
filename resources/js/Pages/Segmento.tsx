import { Head, Link } from '@inertiajs/react';
import LandingLayout from '@/Layouts/LandingLayout';
import { TipoServico } from '@/types';
import { VERDE, VERDE_CLARO, TINTA_SOBRE_VERDE } from '@/lib/marca';

const TEAL = VERDE;
const JADE = VERDE_CLARO;
const TEXTO = 'rgba(232,230,225,0.92)';
const TEXTO_SUAVE = 'rgba(232,230,225,0.5)';

type Mensagem = { de: 'cliente' | 'bot'; texto: string };
type Item = { titulo: string; texto: string };

interface ConteudoSegmento {
    tituloPagina: string;
    selo: string;
    titulo: [string, string];
    subtitulo: string;
    conversa: Mensagem[];
    dores: Item[];
    recursos: Item[];
    perguntas: Item[];
    chamada: string;
}

const CONTEUDO: Record<string, ConteudoSegmento> = {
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

interface Props {
    segmento: string;
    tipoServico: TipoServico;
    trialDias: number;
}

function Conversa({ mensagens }: { mensagens: Mensagem[] }) {
    return (
        <div
            className="mx-auto w-full max-w-xs overflow-hidden rounded-[28px] shadow-2xl"
            style={{ background: '#ECE5DD', border: '7px solid #2b3330' }}
            aria-label="Exemplo de conversa no WhatsApp"
        >
            <div className="flex items-center gap-2 px-4 py-3" style={{ background: '#075E54' }}>
                <div className="h-7 w-7 rounded-full" style={{ background: JADE }} />
                <div className="text-xs font-semibold text-white">Agendamento</div>
            </div>
            <div className="flex flex-col gap-2 px-3 py-4">
                {mensagens.map((m, i) => (
                    <div
                        key={i}
                        className={`max-w-[85%] whitespace-pre-line rounded-lg px-3 py-2 text-[13px] leading-snug text-gray-800 shadow-sm ${m.de === 'cliente' ? 'self-end' : 'self-start'}`}
                        style={{ background: m.de === 'cliente' ? '#DCF8C6' : '#ffffff' }}
                    >
                        {m.texto}
                    </div>
                ))}
            </div>
        </div>
    );
}

function BotaoComecar({ tipoServico, trialDias, texto }: { tipoServico: TipoServico; trialDias: number; texto?: string }) {
    return (
        <Link
            href={route('onboarding.step1', { tipo: tipoServico })}
            className="inline-flex w-full items-center justify-center gap-2 rounded-xl px-6 py-3.5 text-sm font-semibold shadow-lg transition-all hover:brightness-110 sm:w-auto"
            style={{ background: TEAL, color: TINTA_SOBRE_VERDE }}
        >
            {texto ?? `Testar ${trialDias} dias grátis`}
        </Link>
    );
}

export default function Segmento({ segmento, tipoServico, trialDias }: Props) {
    const c = CONTEUDO[segmento] ?? CONTEUDO.clinicas;

    return (
        <LandingLayout>
            <Head title={c.tituloPagina}>
                <meta name="description" content={c.subtitulo} />
            </Head>

            <section className="px-5 pb-16 pt-28 sm:px-6">
                <div className="mx-auto grid max-w-6xl gap-10 lg:grid-cols-2 lg:items-center">
                    <div>
                        <div
                            className="mb-6 inline-flex items-center rounded-full border px-3.5 py-1.5 text-xs font-medium"
                            style={{ borderColor: `${JADE}40`, color: JADE }}
                        >
                            {c.selo}
                        </div>
                        <h1 className="text-[38px] font-bold leading-[1.1] tracking-tight sm:text-5xl" style={{ color: TEXTO }}>
                            {c.titulo[0]}
                            <span className="block" style={{ color: JADE }}>{c.titulo[1]}</span>
                        </h1>
                        <p className="mt-6 max-w-md text-[17px] leading-relaxed" style={{ color: TEXTO_SUAVE }}>
                            {c.subtitulo}
                        </p>
                        <div className="mt-8 flex flex-col gap-3 sm:flex-row sm:items-center">
                            <BotaoComecar tipoServico={tipoServico} trialDias={trialDias} />
                            <Link
                                href={route('precos')}
                                className="w-full rounded-xl px-6 py-3.5 text-center text-sm font-medium transition-all hover:bg-white/5 sm:w-auto"
                                style={{ color: 'rgba(232,230,225,0.65)', border: '1px solid rgba(255,255,255,0.12)' }}
                            >
                                Ver preços
                            </Link>
                        </div>
                        <p className="mt-4 text-xs" style={{ color: 'rgba(232,230,225,0.35)' }}>
                            Sem cartão para começar. Cancele quando quiser.
                        </p>
                    </div>
                    <Conversa mensagens={c.conversa} />
                </div>
            </section>

            <section className="px-5 py-16 sm:px-6" style={{ borderTop: '1px solid rgba(255,255,255,0.05)' }}>
                <div className="mx-auto max-w-5xl">
                    <h2 className="mb-10 text-3xl font-bold" style={{ color: TEXTO }}>O que deixa de dar dor de cabeça</h2>
                    <div className="grid gap-4 md:grid-cols-3">
                        {c.dores.map(d => (
                            <div key={d.titulo} className="rounded-2xl p-6" style={{ background: 'rgba(255,255,255,0.03)', border: '1px solid rgba(255,255,255,0.07)' }}>
                                <h3 className="mb-2 text-[15px] font-semibold" style={{ color: TEXTO }}>{d.titulo}</h3>
                                <p className="text-sm leading-relaxed" style={{ color: TEXTO_SUAVE }}>{d.texto}</p>
                            </div>
                        ))}
                    </div>
                </div>
            </section>

            <section className="px-5 py-16 sm:px-6">
                <div className="mx-auto max-w-5xl">
                    <h2 className="mb-10 text-3xl font-bold" style={{ color: TEXTO }}>Tudo num lugar só</h2>
                    <div className="grid gap-x-10 gap-y-6 sm:grid-cols-2">
                        {c.recursos.map(r => (
                            <div key={r.titulo} className="flex gap-3">
                                <svg className="mt-1 shrink-0" width={16} height={16} viewBox="0 0 24 24" fill="none" stroke={JADE} strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                                    <polyline points="20 6 9 17 4 12" />
                                </svg>
                                <div>
                                    <h3 className="text-[15px] font-semibold" style={{ color: TEXTO }}>{r.titulo}</h3>
                                    <p className="mt-1 text-sm leading-relaxed" style={{ color: TEXTO_SUAVE }}>{r.texto}</p>
                                </div>
                            </div>
                        ))}
                    </div>
                </div>
            </section>

            <section className="px-5 py-16 sm:px-6" style={{ borderTop: '1px solid rgba(255,255,255,0.05)' }}>
                <div className="mx-auto max-w-3xl">
                    <h2 className="mb-8 text-3xl font-bold" style={{ color: TEXTO }}>Perguntas comuns</h2>
                    <div className="flex flex-col gap-3">
                        {c.perguntas.map(p => (
                            <details key={p.titulo} className="rounded-xl px-5 py-4" style={{ background: 'rgba(255,255,255,0.03)', border: '1px solid rgba(255,255,255,0.07)' }}>
                                <summary className="cursor-pointer text-[15px] font-semibold" style={{ color: TEXTO }}>{p.titulo}</summary>
                                <p className="mt-2 text-sm leading-relaxed" style={{ color: TEXTO_SUAVE }}>{p.texto}</p>
                            </details>
                        ))}
                    </div>
                </div>
            </section>

            <section className="px-5 pb-24 pt-8 sm:px-6">
                <div className="mx-auto max-w-3xl rounded-3xl px-6 py-12 text-center" style={{ background: `${TEAL}12`, border: `1px solid ${TEAL}30` }}>
                    <h2 className="text-3xl font-bold" style={{ color: TEXTO }}>{c.chamada}</h2>
                    <p className="mx-auto mt-3 max-w-md text-sm" style={{ color: TEXTO_SUAVE }}>
                        {trialDias} dias para testar com seus clientes de verdade. Sem cartão.
                    </p>
                    <div className="mt-7 flex justify-center">
                        <BotaoComecar tipoServico={tipoServico} trialDias={trialDias} texto="Começar agora" />
                    </div>
                </div>
            </section>
        </LandingLayout>
    );
}
