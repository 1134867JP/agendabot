import { useEffect, useState } from 'react';
import Icone from './Icone';

export type MensagemZap = { de: 'cliente' | 'bot'; texto: string };

interface Props {
    mensagens: MensagemZap[];
    /** Nome no topo da conversa. */
    contato?: string;
    /** Mensagens aparecem uma a uma, com "digitando..." entre elas. */
    animado?: boolean;
    className?: string;
}

/** Quem pediu menos movimento no aparelho vê a conversa inteira de uma vez. */
function prefereMenosMovimento(): boolean {
    return typeof window !== 'undefined'
        && typeof window.matchMedia === 'function'
        && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

/**
 * Celular de exemplo com uma conversa no WhatsApp. É ilustração: fica fora
 * da leitura de tela (o texto ao lado já explica o que acontece).
 */
export default function CelularWhatsApp({ mensagens, contato = 'Agendamento', animado = false, className = '' }: Props) {
    const [visiveis, setVisiveis] = useState(() => (animado && !prefereMenosMovimento() ? 0 : mensagens.length));

    useEffect(() => {
        if (visiveis >= mensagens.length) return;
        const t = setTimeout(() => setVisiveis(v => v + 1), 900 + visiveis * 500);
        return () => clearTimeout(t);
    }, [visiveis, mensagens.length]);

    const digitando = visiveis > 0 && visiveis < mensagens.length;

    return (
        <div
            aria-hidden="true"
            className={`mx-auto w-full max-w-[17.5rem] overflow-hidden rounded-[28px] border-[7px] border-zap-moldura bg-zap-fundo shadow-2xl ${className}`}
        >
            {/* Topo: hora, contato e "online" */}
            <div className="bg-zap-topo px-3 pb-2.5 pt-2 text-white">
                <div className="mb-1.5 flex justify-between px-1 text-[9px] font-medium">
                    <span>9:41</span>
                    <span>▮▮▮</span>
                </div>
                <div className="flex items-center gap-2.5">
                    <span className="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-emerald-400 text-[11px] font-bold text-emerald-900">
                        {contato.charAt(0)}
                    </span>
                    <div className="min-w-0">
                        <p className="truncate text-[13px] font-semibold leading-tight">{contato}</p>
                        <p className="flex items-center gap-1 text-[10px] text-emerald-200">
                            <span className="h-1.5 w-1.5 rounded-full bg-emerald-400" />
                            online
                        </p>
                    </div>
                </div>
            </div>

            {/* Mensagens */}
            <div className="flex min-h-64 flex-col gap-2 px-2.5 py-3">
                {mensagens.slice(0, visiveis).map((m, i) => (
                    <div
                        key={i}
                        className={`site-entra max-w-[88%] whitespace-pre-line rounded-lg px-3 py-2 text-[12.5px] leading-snug text-gray-800 shadow-xs ${
                            m.de === 'cliente' ? 'self-end rounded-tr-none bg-zap-enviada' : 'self-start rounded-tl-none bg-white'
                        }`}
                    >
                        {m.texto}
                    </div>
                ))}
                {digitando && (
                    <div className="flex gap-1 px-2 py-1">
                        {[0, 1, 2].map(i => (
                            <span
                                key={i}
                                className="h-1.5 w-1.5 animate-bounce rounded-full bg-gray-400"
                                style={{ animationDelay: `${i * 0.15}s` }}
                            />
                        ))}
                    </div>
                )}
            </div>

            {/* Barra de digitar */}
            <div className="flex items-center gap-2 bg-zap-barra px-3 py-2">
                <div className="flex-1 rounded-full bg-white px-3 py-1.5 text-[11px] text-gray-400">Mensagem</div>
                <span className="grid h-7 w-7 place-items-center rounded-full bg-zap-topo text-white">
                    <Icone nome="enviar" tamanho={12} />
                </span>
            </div>
        </div>
    );
}
