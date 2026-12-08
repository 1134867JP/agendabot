import { Head } from '@inertiajs/react';
import { FormEvent, useEffect, useRef, useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';

type Message = { from: 'user' | 'bot'; text: string };

const replies = [
    'Olá! Sou o assistente do estabelecimento. Posso consultar horários, serviços ou ajudar com um agendamento.',
    'Perfeito. Para continuar, informe o serviço e o dia que você prefere.',
    'Encontrei estes horários de exemplo: 09:00, 10:30 e 14:00. Qual deles você prefere?',
    'Ótimo! Antes de confirmar, vou revisar o serviço, o profissional, a data e o horário com você.',
];

export default function BotSimulator() {
    const [messages, setMessages] = useState<Message[]>([
        { from: 'bot', text: 'Olá! Esta é uma simulação local. Nenhuma mensagem será enviada e nenhuma chamada de IA será feita.' },
    ]);
    const [input, setInput] = useState('');
    const [index, setIndex] = useState(0);
    const listaRef = useRef<HTMLDivElement>(null);

    // Como num app de mensagens: a conversa acompanha a última mensagem.
    useEffect(() => {
        const lista = listaRef.current;
        if (lista) lista.scrollTo({ top: lista.scrollHeight, behavior: 'smooth' });
    }, [messages.length]);

    function send(event: FormEvent) {
        event.preventDefault();
        const text = input.trim();
        if (!text) return;

        setMessages(current => [
            ...current,
            { from: 'user', text },
            { from: 'bot', text: replies[Math.min(index, replies.length - 1)] },
        ]);
        setIndex(current => current + 1);
        setInput('');
    }

    return (
        <AppLayout title="Simulador do bot" subtitle="Valide o roteiro de atendimento antes de conectar o WhatsApp">
            <Head title="Simulador do bot" />

            <div className="mx-auto max-w-2xl">
                <div className="mb-4 rounded-xl p-4" style={{ background: 'var(--jade-light)', border: '1px solid rgba(0,168,132,0.2)' }}>
                    <p className="text-sm font-medium" style={{ color: 'var(--jade)' }}>Ambiente seguro de teste</p>
                    <p className="mt-1 text-xs" style={{ color: 'var(--text-2)' }}>
                        As respostas são simuladas no navegador. O teste não altera agendamentos, não envia WhatsApp e não consome tokens.
                    </p>
                </div>

                <div className="card overflow-hidden">
                    <div ref={listaRef} className="h-[min(52dvh,480px)] space-y-3 overflow-y-auto overscroll-contain p-4 sm:p-5" aria-live="polite">
                        {messages.map((message, messageIndex) => (
                            <div key={messageIndex} className={`flex ${message.from === 'user' ? 'justify-end' : 'justify-start'}`}>
                                <div
                                    className="max-w-[85%] rounded-2xl px-4 py-2.5 text-sm"
                                    style={{
                                        background: message.from === 'user' ? 'var(--accent)' : 'var(--bg-surface-2)',
                                        color: message.from === 'user' ? 'var(--accent-contrast)' : 'var(--text-1)',
                                    }}
                                >
                                    {message.text}
                                </div>
                            </div>
                        ))}
                    </div>

                    <form onSubmit={send} className="flex gap-2 p-3 sm:p-4" style={{ borderTop: '1px solid var(--border)' }}>
                        <input
                            value={input}
                            onChange={event => setInput(event.target.value)}
                            aria-label="Mensagem para o simulador"
                            placeholder="Ex.: quero agendar um corte"
                            enterKeyHint="send"
                            autoComplete="off"
                            className="min-h-11 min-w-0 flex-1 rounded-full px-4 py-2 text-sm"
                            style={{ background: 'var(--bg-surface-2)', color: 'var(--text-1)', border: '1px solid var(--border-strong)' }}
                        />
                        <button type="submit" disabled={!input.trim()} aria-label="Enviar" className="btn-primary h-11 w-11 shrink-0 justify-center rounded-full p-0 disabled:opacity-50">
                            <svg width={18} height={18} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round" aria-hidden>
                                <path d="M22 2L11 13" /><path d="M22 2l-7 20-4-9-9-4 20-7z" />
                            </svg>
                        </button>
                    </form>
                </div>
            </div>
        </AppLayout>
    );
}
