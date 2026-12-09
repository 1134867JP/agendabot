import { Mensagem } from './tipos';
import { STATUS_DOT, STATUS_LABEL, fmtHora } from './utils';

// ─── Avatar ───────────────────────────────────────────────────────────────────

export function Avatar({ name, size = 'md', placeholder = false }: { name: string; size?: 'sm' | 'md' | 'lg'; placeholder?: boolean }) {
    const letter = name.charAt(0).toUpperCase() || '?';
    // Tom neutro: a cor fica para o que tem significado (status da conversa).
    const palette = { bg: 'var(--bg-surface-2)', color: 'var(--text-2)' };
    const dim = size === 'sm' ? 'h-8 w-8 text-[12px]' : size === 'lg' ? 'h-11 w-11 text-base' : 'h-10 w-10 text-sm';
    return (
        <div
            className={`flex shrink-0 items-center justify-center rounded-full font-semibold ${dim}`}
            style={{ background: palette.bg, color: palette.color }}
        >
            {placeholder ? (
                <svg width={size === 'lg' ? 20 : 17} height={size === 'lg' ? 20 : 17} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                    <path d="M20 21a8 8 0 0 0-16 0"/><circle cx="12" cy="7" r="4"/>
                </svg>
            ) : letter}
        </div>
    );
}

// ─── Status Badge ─────────────────────────────────────────────────────────────

/** Situação escrita, sem selo. Conversa encerrada é o normal e não ganha rótulo. */
export function StatusBadge({ status }: { status: string }) {
    if (status === 'encerrada') return null;
    return (
        <span className="shrink-0 whitespace-nowrap text-xs font-medium" style={{ color: STATUS_DOT[status] ?? 'var(--text-3)' }}>
            {STATUS_LABEL[status] ?? status}
        </span>
    );
}

// ─── Bubble ───────────────────────────────────────────────────────────────────

export function DeliveryIcon({ status }: { status: Mensagem['delivery_status'] }) {
    if (status === 'pending' || status === 'processing') {
        return (
            <svg width={12} height={12} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round" aria-label="Enviando">
                <circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>
            </svg>
        );
    }
    if (status === 'sent') {
        return (
            <svg width={14} height={14} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round" strokeLinejoin="round" aria-label="Enviada">
                <path d="M20 6 9 17l-5-5"/>
            </svg>
        );
    }
    return null;
}

/** Aviso centralizado no meio da conversa (dia, transferência para a equipe). */
export function ChipCentral({ children, tom = 'neutro' }: { children: React.ReactNode; tom?: 'neutro' | 'aviso' }) {
    return (
        <div className="flex justify-center px-4 pb-1.5 pt-3">
            <span
                className="rounded-lg px-3 py-1.5 text-center text-[12px] leading-snug"
                style={tom === 'aviso'
                    ? { background: 'var(--chat-system-bg)', color: 'var(--chat-system-text)', boxShadow: 'var(--chat-shadow)' }
                    : { background: 'var(--chat-chip)', color: 'var(--chat-chip-text)', boxShadow: 'var(--chat-shadow)' }}
            >
                {children}
            </span>
        </div>
    );
}

/** Pontinha do balão, só na primeira mensagem de cada sequência. */
export function Rabicho({ lado, cor }: { lado: 'esquerda' | 'direita'; cor: string }) {
    return (
        <svg
            width={8} height={13} viewBox="0 0 8 13" aria-hidden="true"
            className={`absolute top-0 ${lado === 'esquerda' ? '-left-2' : '-right-2 -scale-x-100'}`}
            style={{ color: cor }}
        >
            <path d="M8 0H1.5C.4 0 0 .9.6 1.7L8 11.5V0Z" fill="currentColor"/>
        </svg>
    );
}

export function Bubble({ msg, prevRemetente }: { msg: Mensagem; prevRemetente?: string }) {
    const isCliente = msg.remetente === 'cliente';
    const isBot = msg.remetente === 'bot';
    const novoGrupo = msg.remetente !== prevRemetente;
    const showLabel = !isCliente && novoGrupo;
    const cor = isCliente ? 'var(--chat-in)' : 'var(--chat-out)';

    // Áudio transcrito pelo bot: mostra a transcrição sem o marcador técnico.
    const transcricao = msg.tipo === 'audio' && msg.conteudo?.startsWith('[áudio transcrito]')
        ? msg.conteudo.replace('[áudio transcrito]', '').trim()
        : null;
    const soMarcador = msg.tipo !== 'texto' && /^\[(áudio|imagem|vídeo|documento|figurinha)\]$/.test(msg.conteudo ?? '');
    const texto = transcricao ?? (soMarcador ? '' : msg.conteudo);

    const mediaUrl = (msg.tipo !== 'texto' && msg.evolution_message_id)
        ? route('tenant.conversas.media', { conversa: msg.conversa_id, mensagem: msg.id })
        : null;
    const falhou = msg.delivery_status === 'failed';
    const temTexto = msg.tipo === 'texto' || !!texto;

    const meta = (
        <>
            {falhou && <span className="font-semibold" style={{ color: 'var(--danger-text)' }}>Falha no envio ·</span>}
            {fmtHora(msg.enviada_em)}
            {!isCliente && <DeliveryIcon status={msg.delivery_status} />}
        </>
    );

    return (
        <div className={`flex ${isCliente ? 'justify-start' : 'justify-end'} ${novoGrupo ? 'mt-2.5' : 'mt-0.5'}`}>
            <div
                className={`anim-bubble relative max-w-[85%] sm:max-w-[70%] lg:max-w-[60%] ${isCliente ? 'origin-top-left' : 'origin-top-right'}`}
                style={{
                    background: cor,
                    color: 'var(--chat-text)',
                    borderRadius: novoGrupo ? (isCliente ? '0 8px 8px 8px' : '8px 0 8px 8px') : '8px',
                    boxShadow: 'var(--chat-shadow)',
                    wordBreak: 'break-word',
                }}
            >
                {novoGrupo && <Rabicho lado={isCliente ? 'esquerda' : 'direita'} cor={cor} />}

                <div className="overflow-hidden rounded-[inherit]">
                    {showLabel && (
                        <p className="px-2.5 pt-1.5 text-[12.5px] font-semibold leading-4" style={{ color: isBot ? 'var(--chat-label-bot)' : 'var(--chat-label-humano)' }}>
                            {isBot ? 'Bot' : 'Equipe'}
                        </p>
                    )}

                    {/* Imagem */}
                    {msg.tipo === 'imagem' && mediaUrl && (
                        <div className="p-1">
                            <img
                                src={mediaUrl}
                                alt={msg.conteudo || 'imagem'}
                                loading="lazy"
                                className="block w-full max-w-xs cursor-pointer rounded-md object-cover"
                                style={{ maxHeight: '280px' }}
                                onClick={() => window.open(mediaUrl, '_blank')}
                            />
                        </div>
                    )}

                    {/* Áudio */}
                    {msg.tipo === 'audio' && mediaUrl && (
                        <div className="px-2 pt-2">
                            <audio controls src={mediaUrl} className="w-full max-w-[260px]" style={{ height: '36px' }} />
                        </div>
                    )}

                    {/* Vídeo */}
                    {msg.tipo === 'video' && mediaUrl && (
                        <div className="p-1">
                            <video controls src={mediaUrl} className="block w-full max-w-xs rounded-md" style={{ maxHeight: '280px' }} />
                        </div>
                    )}

                    {/* Documento / Sticker / Fallback */}
                    {(msg.tipo === 'documento' || msg.tipo === 'sticker' || (!mediaUrl && msg.tipo !== 'texto')) && (
                        <div className="flex items-center gap-2 px-2.5 pt-2">
                            <span className="text-[12px] font-medium" style={{ color: 'var(--chat-meta)' }}>
                                {msg.tipo === 'documento' ? 'Documento' : msg.tipo === 'sticker' ? 'Figurinha' : msg.tipo === 'audio' ? '🎤 Áudio' : 'Anexo'}
                            </span>
                            {!transcricao && msg.tipo !== 'audio' && (
                                <span className="text-[12px]">{msg.conteudo || msg.tipo}</span>
                            )}
                            {mediaUrl && (
                                <a href={mediaUrl} target="_blank" rel="noreferrer" className="text-[12px] font-medium" style={{ color: 'var(--accent)' }}>
                                    Baixar
                                </a>
                            )}
                        </div>
                    )}

                    {temTexto ? (
                        // O horário fica no canto do balão, na mesma linha do fim do
                        // texto quando cabe; o espaço invisível reserva o lugar dele.
                        <p className={`px-2.5 pb-1.5 text-[14.5px] leading-[1.35] ${showLabel || msg.tipo !== 'texto' ? 'pt-0.5' : 'pt-1.5'}`} style={{ whiteSpace: 'pre-wrap' }}>
                            {transcricao && (
                                <span className="mb-0.5 block text-[11px] font-semibold" style={{ color: 'var(--accent)' }}>Transcrição</span>
                            )}
                            {texto}
                            <span aria-hidden="true" className={`inline-block ${falhou ? 'w-36' : isCliente ? 'w-11' : 'w-[3.75rem]'}`} />
                        </p>
                    ) : null}

                    <span
                        className={`${temTexto ? 'absolute bottom-1 right-2' : 'flex justify-end px-2 pb-1 pt-0.5'} flex items-center gap-1 text-[11px] leading-none tabular-nums`}
                        style={{ color: 'var(--chat-meta)' }}
                    >
                        {meta}
                    </span>
                </div>
            </div>
        </div>
    );
}

// ─── Send icon ────────────────────────────────────────────────────────────────

export function SendIcon() {
    return (
        <svg width={18} height={18} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
            <line x1="22" y1="2" x2="11" y2="13"/>
            <polygon points="22 2 15 22 11 13 2 9 22 2"/>
        </svg>
    );
}
