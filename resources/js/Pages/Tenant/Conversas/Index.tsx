import { useState, useEffect, useRef, useCallback } from 'react';
import { Head, InfiniteScroll, router, useForm, usePage } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import Modal from '@/Components/Modal';
import FormField from '@/Components/UI/FormField';
import { PageProps } from '@/types';
import { useNotificacoes } from '@/hooks/useNotificacoes';

// ─── Types ────────────────────────────────────────────────────────────────────

interface Cliente {
    id: number;
    nome: string;
    telefone: string;
}

type TipoMensagem = 'texto' | 'imagem' | 'audio' | 'video' | 'documento' | 'sticker';

interface Mensagem {
    id: number;
    conversa_id: number;
    remetente: 'cliente' | 'bot' | 'humano';
    tipo: TipoMensagem;
    conteudo: string;
    evolution_message_id: string | null;
    enviada_em: string;
    delivery_status?: 'pending' | 'processing' | 'sent' | 'failed' | null;
}

interface Conversa {
    id: number;
    cliente: Cliente | null;
    telefone_cliente: string;
    status_v2: 'ativa' | 'aguardando_humano' | 'em_atendimento_humano' | 'encerrada';
    ultima_mensagem_em: string | null;
    mensagens?: Mensagem[];
}

interface Props extends PageProps {
    conversas: { data: Conversa[] };
    filtros: { status_v2?: string; busca?: string };
}

interface SyncStatus {
    status: 'idle' | 'queued' | 'running' | 'completed' | 'failed' | 'cancelled';
    processed?: number;
    total?: number;
    imported?: number;
    ignored?: number;
    errors?: number;
    removed?: number;
    message?: string;
}

// ─── Helpers ──────────────────────────────────────────────────────────────────

const STATUS_LABEL: Record<string, string> = {
    ativa:                 'Ativa',
    aguardando_humano:     'Aguardando equipe',
    em_atendimento_humano: 'Em atendimento',
    encerrada:             'Encerrada',
};

const STATUS_DOT: Record<string, string> = {
    ativa:                 'var(--tone-green)',
    aguardando_humano:     'var(--tone-amber-fg)',
    em_atendimento_humano: 'var(--tone-indigo-fg)',
    encerrada:             'var(--text-3)',
};

function dataDaApi(valor: string): Date {
    const normalizado = valor.includes('T') ? valor : valor.replace(' ', 'T');
    const temFuso = /(?:Z|[+-]\d{2}:?\d{2})$/.test(normalizado);

    // Alguns registros chegam como UTC sem o sufixo Z. Sem ele, o navegador
    // interpreta 01:19 como hora local e exibe três horas adiantado no Brasil.
    return new Date(temFuso ? normalizado : `${normalizado}Z`);
}

function fmtHora(iso: string) {
    return dataDaApi(iso).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
}

function chaveDia(iso: string): string {
    const d = dataDaApi(iso);
    return `${d.getFullYear()}-${d.getMonth()}-${d.getDate()}`;
}

function fmtDia(iso: string): string {
    const d = dataDaApi(iso);
    const inicio = (x: Date) => new Date(x.getFullYear(), x.getMonth(), x.getDate()).getTime();
    const dias = Math.round((inicio(new Date()) - inicio(d)) / 86400000);
    if (dias === 0) return 'Hoje';
    if (dias === 1) return 'Ontem';
    if (dias > 1 && dias < 7) {
        const semana = d.toLocaleDateString('pt-BR', { weekday: 'long' });
        return semana.charAt(0).toUpperCase() + semana.slice(1);
    }
    return d.toLocaleDateString('pt-BR', { day: '2-digit', month: 'short', year: dias > 300 ? 'numeric' : undefined }).replace('.', '');
}

function fmtRelativo(iso: string | null) {
    if (!iso) return '';
    const d = dataDaApi(iso);
    const agora = new Date();
    const diffMin = Math.floor((agora.getTime() - d.getTime()) / 60000);
    if (diffMin < 1)  return 'agora';
    if (diffMin < 60) return `${diffMin}m`;
    const diffH = Math.floor(diffMin / 60);
    if (diffH < 24)   return `${diffH}h`;
    return d.toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' });
}

function nomeRealDe(c: Conversa): string | null {
    const nome = c.cliente?.nome?.trim();
    if (!nome) return null;

    const normalizado = nome.toLowerCase();
    const placeholders = ['', 'você', 'you', 'cliente whatsapp'];
    const pareceTelefone = /^\+?[\d\s().-]+$/.test(nome);

    return pareceTelefone || placeholders.includes(normalizado) ? null : nome;
}

function formatarTelefone(telefone: string): string {
    const n = telefone.replace(/\D/g, '');
    const br = n.startsWith('55') ? n.slice(2) : n;

    if (br.length === 11) return `+55 (${br.slice(0, 2)}) ${br.slice(2, 7)}-${br.slice(7)}`;
    if (br.length === 10) return `+55 (${br.slice(0, 2)}) ${br.slice(2, 6)}-${br.slice(6)}`;

    return telefone;
}

function nomeDe(c: Conversa): string {
    return nomeRealDe(c) ?? formatarTelefone(c.telefone_cliente);
}

// ─── Avatar ───────────────────────────────────────────────────────────────────

const AVATAR_PALETTES = [
    { bg: 'rgba(99,102,241,0.22)',  color: 'var(--tone-indigo-fg)' },
    { bg: 'rgba(0,168,132,0.20)',   color: 'var(--tone-green)' },
    { bg: 'rgba(251,191,36,0.20)',  color: 'var(--tone-amber-fg)' },
    { bg: 'rgba(239,68,68,0.18)',   color: 'var(--danger-text)' },
    { bg: 'rgba(168,85,247,0.20)',  color: 'var(--tone-purple-fg)' },
    { bg: 'rgba(59,130,246,0.20)',  color: 'var(--tone-blue-fg)' },
];

function Avatar({ name, size = 'md', placeholder = false }: { name: string; size?: 'sm' | 'md' | 'lg'; placeholder?: boolean }) {
    const letter = name.charAt(0).toUpperCase() || '?';
    const palette = AVATAR_PALETTES[(name.charCodeAt(0) || 0) % AVATAR_PALETTES.length];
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

function StatusBadge({ status }: { status: string }) {
    const dot = STATUS_DOT[status] ?? 'var(--text-3)';
    return (
        <span className="flex items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-medium whitespace-nowrap" style={{ background: 'var(--bg-surface-2)', color: dot }}>
            <span className="h-1.5 w-1.5 rounded-full shrink-0" style={{ background: dot }} />
            {STATUS_LABEL[status] ?? status}
        </span>
    );
}

// ─── Bubble ───────────────────────────────────────────────────────────────────

function DeliveryIcon({ status }: { status: Mensagem['delivery_status'] }) {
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
function ChipCentral({ children, tom = 'neutro' }: { children: React.ReactNode; tom?: 'neutro' | 'aviso' }) {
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
function Rabicho({ lado, cor }: { lado: 'esquerda' | 'direita'; cor: string }) {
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

function Bubble({ msg, prevRemetente }: { msg: Mensagem; prevRemetente?: string }) {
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
                                <span className="mb-0.5 block text-[11px] font-semibold uppercase tracking-wide" style={{ color: 'var(--accent)' }}>Transcrição</span>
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

function SendIcon() {
    return (
        <svg width={18} height={18} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
            <line x1="22" y1="2" x2="11" y2="13"/>
            <polygon points="22 2 15 22 11 13 2 9 22 2"/>
        </svg>
    );
}

// ─── Modal Nova Conversa ──────────────────────────────────────────────────────

function NovaConversaModal({ onClose, initialTelefone = '' }: { onClose: () => void; initialTelefone?: string }) {
    const { data, setData, post, processing, errors, reset } = useForm({
        telefone: initialTelefone,
        mensagem: '',
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post(route('tenant.conversas.iniciar'), {
            onSuccess: () => { reset(); onClose(); },
        });
    };

    return (
        <Modal show maxWidth="sm" onClose={onClose}>
            <div className="p-5 sm:p-6">
                <div className="mb-4 flex items-center justify-between">
                    <h3 className="text-lg font-semibold text-primary" style={{ fontFamily: 'Instrument Serif, Georgia, serif' }}>
                        Nova conversa
                    </h3>
                    <button
                        onClick={onClose}
                        style={{ color: 'var(--text-3)' }}
                        className="hover:text-primary transition-colors text-lg leading-none"
                    >
                        ✕
                    </button>
                </div>

                <form onSubmit={submit} className="space-y-3">
                    <FormField label="Telefone (com DDD e código do país)" htmlFor="nova-conversa-telefone" error={errors.telefone} required>
                        <input
                            id="nova-conversa-telefone"
                            type="tel"
                            value={data.telefone}
                            onChange={e => setData('telefone', e.target.value)}
                            placeholder="Ex: 5549999999999"
                            className="input"
                            autoFocus
                        />
                    </FormField>
                    <FormField label="Mensagem" htmlFor="nova-conversa-mensagem" error={errors.mensagem} required>
                        <textarea
                            id="nova-conversa-mensagem"
                            value={data.mensagem}
                            onChange={e => setData('mensagem', e.target.value)}
                            placeholder="Olá! Tudo bem?"
                            rows={3}
                            className="input resize-none"
                        />
                    </FormField>
                    <div className="flex flex-col-reverse gap-2 pt-1 sm:flex-row sm:justify-end">
                        <button type="button" onClick={onClose} className="btn-secondary">
                            Cancelar
                        </button>
                        <button
                            type="submit"
                            disabled={processing || !data.telefone.trim() || !data.mensagem.trim()}
                            className="btn-primary"
                        >
                            {processing ? 'Enviando…' : 'Enviar'}
                        </button>
                    </div>
                </form>
            </div>
        </Modal>
    );
}

function RenomearContatoModal({ conversa, onClose, onSaved }: { conversa: Conversa; onClose: () => void; onSaved: (nome: string) => void }) {
    const { data, setData, patch, processing, errors } = useForm({
        nome: nomeRealDe(conversa) ?? '',
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        const nome = data.nome.trim();
        if (!nome) return;

        patch(route('tenant.conversas.cliente.nome', conversa.id), {
            preserveScroll: true,
            onSuccess: () => {
                onSaved(nome);
                onClose();
            },
        });
    };

    return (
        <Modal show maxWidth="sm" onClose={onClose}>
            <div className="p-5 sm:p-6">
                <div className="mb-4 flex items-center justify-between gap-3">
                    <div>
                        <h3 id="renomear-contato-titulo" className="text-lg font-semibold text-primary" style={{ fontFamily: 'Instrument Serif, Georgia, serif' }}>
                            Nome do contato
                        </h3>
                        <p className="mt-0.5 text-xs" style={{ color: 'var(--text-3)' }}>{formatarTelefone(conversa.telefone_cliente)}</p>
                    </div>
                    <button type="button" onClick={onClose} aria-label="Fechar" className="rounded-lg p-2 transition-colors hover:bg-surface-2" style={{ color: 'var(--text-3)' }}>
                        <svg width={16} height={16} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round"><path d="M18 6 6 18M6 6l12 12"/></svg>
                    </button>
                </div>

                <form onSubmit={submit}>
                    <FormField label="Como sua equipe reconhece esse cliente?" htmlFor="nome-contato" error={errors.nome} required>
                        <input
                            id="nome-contato"
                            value={data.nome}
                            onChange={e => setData('nome', e.target.value)}
                            placeholder="Ex: Mariana Silva"
                            maxLength={120}
                            className="input"
                            autoFocus
                        />
                    </FormField>

                    <div className="mt-4 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                        <button type="button" onClick={onClose} className="btn-secondary">Cancelar</button>
                        <button type="submit" disabled={processing || !data.nome.trim()} className="btn-primary">
                            {processing ? 'Salvando…' : 'Salvar nome'}
                        </button>
                    </div>
                </form>
            </div>
        </Modal>
    );
}

// ─── Main ─────────────────────────────────────────────────────────────────────

export default function ConversasIndex({ conversas, filtros }: Props) {
    const { auth, tenantPapel } = usePage<PageProps<{ tenantPapel?: string | null }>>().props;
    const podeSincronizar = auth.user.is_super_admin || tenantPapel === 'admin';
    const [selecionada,    setSelecionada]    = useState<Conversa | null>(null);
    const [mensagens,      setMensagens]      = useState<Mensagem[]>([]);
    const [carregando,     setCarregando]     = useState(false);
    const [assumindo,      setAssumindo]      = useState(false);
    const [showChat,       setShowChat]       = useState(false);
    // No celular, a lista rola como as outras telas (a página inteira). Só a
    // conversa aberta, e as duas colunas no computador, usam a tela fixa com
    // rolagem interna, para o campo de mensagem ficar sempre embaixo.
    const [duasColunas, setDuasColunas] = useState(() => typeof window !== 'undefined' && window.matchMedia('(min-width: 768px)').matches);
    useEffect(() => {
        const mq = window.matchMedia('(min-width: 768px)');
        const atualizar = () => setDuasColunas(mq.matches);
        mq.addEventListener('change', atualizar);
        return () => mq.removeEventListener('change', atualizar);
    }, []);
    const telaFixa = duasColunas || showChat;
    // No celular, a conversa aberta ocupa a tela inteira, como no WhatsApp: sem
    // a navegação inferior e sem a moldura, para sobrar espaço às mensagens.
    const conversaNoCelular = showChat && !duasColunas;
    const [showModalNova,  setShowModalNova]  = useState(false);
    const [showRenomear,   setShowRenomear]   = useState(false);
    const [sincronizando,  setSincronizando]  = useState(false);
    const [cancelandoSync, setCancelandoSync] = useState(false);
    const [syncStatus, setSyncStatus] = useState<SyncStatus | null>(null);
    const [syncVisivel, setSyncVisivel] = useState(false);

    useEffect(() => {
        if (new URLSearchParams(window.location.search).get('nova') === '1') {
            setShowModalNova(true);
        }
    }, []);
    const [busca,          setBusca]          = useState(filtros.busca ?? '');
    const buscaRef = useRef<HTMLInputElement>(null);

    const chatRef      = useRef<HTMLDivElement>(null);
    const intervalRef  = useRef<ReturnType<typeof setInterval> | null>(null);
    const syncRef      = useRef<ReturnType<typeof setInterval> | null>(null);
    const syncWasActiveRef = useRef(false);

    const { data, setData, post, processing, reset } = useForm<{ conteudo: string }>({ conteudo: '' });

    const scrollBottom = () => {
        setTimeout(() => { if (chatRef.current) chatRef.current.scrollTop = chatRef.current.scrollHeight; }, 60);
    };

    const buscarMensagens = useCallback(async (conversa: Conversa, silent = false) => {
        if (!silent) setCarregando(true);
        try {
            const res = await fetch(route('tenant.conversas.mensagens', conversa.id), {
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
            });
            if (!res.ok) return;
            // Na atualização automática, só desce se a pessoa já estava no fim
            // da conversa; se ela subiu para ler algo antigo, fica onde está.
            const el = chatRef.current;
            const estavaNoFim = !el || el.scrollHeight - el.scrollTop - el.clientHeight < 120;
            setMensagens(await res.json());
            if (!silent || estavaNoFim) scrollBottom();
        } catch { /* ignore */ } finally {
            if (!silent) setCarregando(false);
        }
    }, []);

    // Detecta a mensagem mais recente pela identidade e horário, sem depender do
    // contador de não lidas. Assim a conversa aberta e a lista se atualizam juntas.
    const { novaMensagem, ultimaConversaId, resetarNovaMensagem } = useNotificacoes(true);
    useEffect(() => {
        if (!novaMensagem) return;

        router.reload({
            only: ['conversas'],
            reset: ['conversas'],
        });

        if (selecionada && ultimaConversaId === selecionada.id) {
            void buscarMensagens(selecionada, true);
        }

        resetarNovaMensagem();
    }, [buscarMensagens, novaMensagem, resetarNovaMensagem, selecionada, ultimaConversaId]);

    const pararPolling = () => {
        if (intervalRef.current) { clearInterval(intervalRef.current); intervalRef.current = null; }
    };

    const iniciarPolling = useCallback((c: Conversa) => {
        pararPolling();
        intervalRef.current = setInterval(() => buscarMensagens(c, true), 5000);
    }, [buscarMensagens]);

    const selecionar = (c: Conversa) => {
        pararPolling();
        setSelecionada(c);
        setShowRenomear(false);
        setMensagens([]);
        setShowChat(true);
        buscarMensagens(c).then(() => scrollBottom());
        iniciarPolling(c);
    };

    const assumir = (onSuccess?: () => void) => {
        if (!selecionada) return;
        setAssumindo(true);
        router.post(route('tenant.conversas.assumir', selecionada.id), {}, {
            preserveScroll: true,
            onSuccess: () => { setSelecionada(p => p ? { ...p, status_v2: 'em_atendimento_humano' } : null); onSuccess?.(); },
            onFinish: () => setAssumindo(false),
        });
    };

    const devolver = () => {
        if (!selecionada) return;
        router.post(route('tenant.conversas.devolver', selecionada.id), {}, {
            preserveScroll: true,
            onSuccess: () => setSelecionada(p => p ? { ...p, status_v2: 'ativa' } : null),
        });
    };

    const enviar = (e: React.FormEvent) => {
        e.preventDefault();
        if (!selecionada || !data.conteudo.trim()) return;

        post(route('tenant.conversas.enviar', selecionada.id), {
            preserveScroll: true,
            onSuccess: () => {
                setSelecionada(atual => atual ? { ...atual, status_v2: 'em_atendimento_humano' } : null);
                reset('conteudo');
                buscarMensagens(selecionada).then(() => scrollBottom());
            },
        });
    };

    const filtrarStatus = (status: string) => {
        router.get(route('tenant.conversas.index'), {
            status_v2: status || undefined,
            busca: busca.trim() || undefined,
        }, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            only: ['conversas', 'filtros'],
            reset: ['conversas'],
        });
    };

    useEffect(() => {
        const termoAtual = filtros.busca ?? '';
        if (busca === termoAtual) return;

        const timeout = window.setTimeout(() => {
            router.get(route('tenant.conversas.index'), {
                status_v2: filtros.status_v2 || undefined,
                busca: busca.trim() || undefined,
            }, {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                only: ['conversas', 'filtros'],
                reset: ['conversas'],
            });
        }, 350);

        return () => window.clearTimeout(timeout);
    }, [busca, filtros.busca, filtros.status_v2]);

    const pararSyncPolling = () => {
        if (syncRef.current) {
            clearInterval(syncRef.current);
            syncRef.current = null;
        }
        setSincronizando(false);
    };

    const consultarStatusSync = async () => {
        try {
            const response = await fetch(route('tenant.conversas.sincronizacao.status'), {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (! response.ok) return;

            const status = await response.json() as SyncStatus;
            setSyncStatus(status);
            if (status.status !== 'idle') setSyncVisivel(true);

            const ativo = status.status === 'queued' || status.status === 'running';
            const estavaAtivo = syncWasActiveRef.current;
            syncWasActiveRef.current = ativo;
            setSincronizando(ativo);

            if (! ativo) {
                if (syncRef.current) {
                    clearInterval(syncRef.current);
                    syncRef.current = null;
                }
                if (status.status === 'completed' && estavaAtivo) {
                    router.reload({ only: ['conversas'], reset: ['conversas'] });
                }
            }
        } catch {
            // Mantém a tela utilizável mesmo se a consulta de progresso falhar.
        }
    };

    const iniciarSyncPolling = () => {
        if (syncRef.current) clearInterval(syncRef.current);
        void consultarStatusSync();
        syncRef.current = setInterval(() => void consultarStatusSync(), 2000);
    };

    useEffect(() => {
        if (podeSincronizar) iniciarSyncPolling();
        return () => {
            pararPolling();
            if (syncRef.current) clearInterval(syncRef.current);
        };
    }, [podeSincronizar]);

    useEffect(() => {
        if (syncStatus?.status !== 'completed') return;

        const timeout = window.setTimeout(() => setSyncVisivel(false), 8000);
        return () => window.clearTimeout(timeout);
    }, [syncStatus?.status]);

    const sincronizar = () => {
        setSincronizando(true);
        setSyncVisivel(true);
        syncWasActiveRef.current = true;
        setSyncStatus({
            status: 'queued',
            processed: 0,
            total: 0,
            imported: 0,
            message: 'Preparando a sincronização.',
        });

        router.post(route('tenant.conversas.sincronizar'), {}, {
            preserveScroll: true,
            onSuccess: iniciarSyncPolling,
            onError: () => {
                pararSyncPolling();
                setSyncStatus({
                    status: 'failed',
                    message: 'Não foi possível iniciar. Verifique a conexão do WhatsApp.',
                });
            },
        });
    };

    const cancelarSincronizacao = async () => {
        if (!sincronizando || cancelandoSync) return;

        setCancelandoSync(true);
        try {
            const csrf = (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content;
            const response = await fetch(route('tenant.conversas.sincronizacao.cancelar'), {
                method: 'POST',
                credentials: 'include',
                headers: {
                    'X-CSRF-TOKEN': csrf ?? '',
                    'X-Requested-With': 'XMLHttpRequest',
                    Accept: 'application/json',
                },
            });

            if (!response.ok) return;

            const result = await response.json() as { status: SyncStatus };
            setSyncStatus(result.status);
            syncWasActiveRef.current = false;
            pararSyncPolling();
        } finally {
            setCancelandoSync(false);
        }
    };

    const previewDe = (c: Conversa) => {
        const texto = c.mensagens?.[0]?.conteudo;
        if (!texto) return formatarTelefone(c.telefone_cliente);
        return texto.length > 48 ? texto.slice(0, 48) + '…' : texto;
    };

    const statusFiltros = [
        { label: 'Todas',          value: '' },
        { label: 'Ativas',         value: 'ativa' },
        { label: 'Aguardando',     value: 'aguardando_humano' },
        { label: 'Em atendimento', value: 'em_atendimento_humano' },
        { label: 'Encerradas',     value: 'encerrada' },
    ];

    const emAtendimento = selecionada?.status_v2 === 'em_atendimento_humano';
    const dotColor = selecionada ? (STATUS_DOT[selecionada.status_v2] ?? 'var(--text-3)') : '';
    const syncAtivo = syncStatus?.status === 'queued' || syncStatus?.status === 'running';
    const syncProgresso = syncStatus?.total
        ? Math.round(((syncStatus.processed ?? 0) / syncStatus.total) * 100)
        : 0;

    return (
        <AppLayout title="" fullHeight={telaFixa} immersiveMobile={conversaNoCelular}>
            <Head title="Conversas WhatsApp" />

            <div
                className={conversaNoCelular
                    ? 'flex flex-1 min-h-0 overflow-hidden'
                    : telaFixa ? 'flex flex-1 min-h-0 overflow-hidden rounded-xl mx-3 mb-3 md:mx-4 md:mb-4' : 'flex overflow-hidden rounded-xl'}
                style={{ border: conversaNoCelular ? undefined : '1px solid var(--border)', background: 'var(--bg-surface)' }}
            >
                {/* ── Painel esquerdo — lista de conversas ────────────────── */}
                <div
                    className={`flex flex-col shrink-0 w-full md:w-72 ${showChat ? 'hidden md:flex' : 'flex'}`}
                    style={{ borderRight: '1px solid var(--border)' }}
                >
                    {/* Header */}
                    <div className="px-4 pt-3.5 pb-2" style={{ borderBottom: '1px solid var(--border)' }}>
                        <div className="flex items-center justify-between gap-2 mb-2.5">
                            <h2 className="text-[15px] font-semibold text-primary" style={{ fontFamily: 'Instrument Serif, Georgia, serif' }}>
                                Conversas
                            </h2>
                            <div className="flex items-center gap-1.5">
                                {podeSincronizar && <button
                                    onClick={sincronizar}
                                    disabled={sincronizando}
                                    title={sincronizando ? 'Sincronização em andamento' : 'Sincronizar conversas do WhatsApp'}
                                    aria-label={sincronizando ? 'Sincronização em andamento' : 'Sincronizar conversas do WhatsApp'}
                                    className="flex h-9 w-9 items-center justify-center rounded-full transition-colors hover:bg-surface-2 disabled:opacity-60"
                                    style={{ color: sincronizando ? 'var(--jade)' : 'var(--text-3)' }}
                                >
                                    <svg
                                        width={14} height={14} viewBox="0 0 24 24" fill="none"
                                        stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round"
                                        className={sincronizando ? 'animate-spin' : ''}
                                    >
                                        <polyline points="23 4 23 10 17 10"/>
                                        <path d="M20.49 15a9 9 0 11-2.12-9.36L23 10"/>
                                    </svg>
                                </button>}
                                <button
                                    onClick={() => setShowModalNova(true)}
                                    title="Nova conversa"
                                    aria-label="Iniciar nova conversa"
                                    className="flex h-10 w-10 items-center justify-center rounded-full transition-colors hover:bg-surface-2"
                                    style={{ color: 'var(--jade)' }}
                                >
                                    <svg width={14} height={14} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round">
                                        <line x1="12" y1="5" x2="12" y2="19"/>
                                        <line x1="5" y1="12" x2="19" y2="12"/>
                                    </svg>
                                </button>
                            </div>
                        </div>

                        {podeSincronizar && syncVisivel && syncStatus && syncStatus.status !== 'idle' && (
                            <div
                                className={`rounded-xl ${syncStatus.status === 'completed' ? 'mb-2 p-2.5' : 'mb-3 p-3'}`}
                                style={{
                                    background: syncStatus.status === 'failed' ? 'rgba(239,68,68,.08)' : 'var(--bg-surface-2)',
                                    border: `1px solid ${syncStatus.status === 'failed' ? 'rgba(239,68,68,.22)' : 'var(--border)'}`,
                                }}
                                role="status"
                                aria-live="polite"
                            >
                                <div className="flex items-start justify-between gap-3">
                                    <div className="min-w-0">
                                        <p className="text-xs font-semibold text-primary">
                                            {syncStatus.status === 'queued' && 'Aguardando processamento'}
                                            {syncStatus.status === 'running' && 'Sincronizando conversas'}
                                            {syncStatus.status === 'completed' && 'Conversas atualizadas'}
                                            {syncStatus.status === 'failed' && 'Falha na sincronização'}
                                            {syncStatus.status === 'cancelled' && 'Sincronização interrompida'}
                                        </p>
                                        {syncStatus.status === 'completed' ? (
                                            <p className="mt-0.5 text-[10px] leading-relaxed" style={{ color: 'var(--text-3)' }}>
                                                {syncStatus.imported ?? 0} mensagens importadas
                                                {(syncStatus.removed ?? 0) > 0 && ` · ${syncStatus.removed} itens vazios limpos`}
                                                {(syncStatus.errors ?? 0) > 0 && ` · ${syncStatus.errors} falhas`}
                                            </p>
                                        ) : (
                                            <p className="mt-0.5 text-[11px] leading-relaxed" style={{ color: 'var(--text-3)' }}>
                                                {syncStatus.message}
                                            </p>
                                        )}
                                    </div>
                                    {syncAtivo && <span className="h-4 w-4 shrink-0 animate-spin rounded-full border-2 border-(--border-strong) border-t-(--jade)" />}
                                    {!syncAtivo && (
                                        <button
                                            type="button"
                                            onClick={() => setSyncVisivel(false)}
                                            aria-label="Fechar aviso de sincronização"
                                            className="flex h-6 w-6 shrink-0 items-center justify-center rounded-md transition-colors hover:bg-surface"
                                            style={{ color: 'var(--text-3)' }}
                                        >
                                            <svg width={12} height={12} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round"><path d="M18 6 6 18M6 6l12 12"/></svg>
                                        </button>
                                    )}
                                </div>

                                {syncStatus.status === 'running' && (syncStatus.total ?? 0) > 0 && (
                                    <div className="mt-2.5">
                                        <div className="mb-1 flex items-center justify-between text-[10px]" style={{ color: 'var(--text-3)' }}>
                                            <span>{syncStatus.processed ?? 0} de {syncStatus.total} conversas</span>
                                            <span>{syncProgresso}%</span>
                                        </div>
                                        <div className="h-1.5 overflow-hidden rounded-full" style={{ background: 'var(--border)' }}>
                                            <div className="h-full rounded-full transition-all" style={{ width: `${syncProgresso}%`, background: 'var(--jade)' }} />
                                        </div>
                                    </div>
                                )}

                                {syncAtivo && (
                                    <button
                                        type="button"
                                        onClick={cancelarSincronizacao}
                                        disabled={cancelandoSync}
                                        className="mt-2 text-xs font-semibold disabled:opacity-60"
                                        style={{ color: 'var(--danger-text)' }}
                                    >
                                        {cancelandoSync ? 'Interrompendo…' : 'Parar sincronização'}
                                    </button>
                                )}

                                {(syncStatus.status === 'failed' || syncStatus.status === 'cancelled') && (
                                    <button type="button" onClick={sincronizar} className="mt-2 text-xs font-semibold" style={{ color: 'var(--danger-text)' }}>
                                        Tentar novamente
                                    </button>
                                )}
                            </div>
                        )}

                        {/* Campo de pesquisa estilo WhatsApp Web */}
                        <div className="relative mb-2.5">
                            <svg
                                className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2"
                                width={13} height={13} viewBox="0 0 24 24" fill="none"
                                stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round"
                                style={{ color: 'var(--text-3)' }}
                            >
                                <circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/>
                            </svg>
                            <input
                                ref={buscaRef}
                                type="text"
                                value={busca}
                                onChange={e => setBusca(e.target.value)}
                                aria-label="Pesquisar conversas"
                                placeholder="Pesquisar conversa…"
                                className="w-full rounded-full py-2 pl-8 pr-8 text-[12px] outline-hidden transition-colors"
                                style={{
                                    background: 'var(--bg-surface-2)',
                                    color: 'var(--text-1)',
                                    border: '1px solid var(--border)',
                                }}
                                onFocus={e => (e.currentTarget.style.borderColor = 'var(--accent)')}
                                onBlur={e  => (e.currentTarget.style.borderColor = 'var(--border)')}
                            />
                            {busca && (
                                <button
                                    onClick={() => { setBusca(''); buscaRef.current?.focus(); }}
                                    aria-label="Limpar busca"
                                    className="absolute right-1 top-1/2 flex h-8 w-8 -translate-y-1/2 items-center justify-center rounded-full"
                                    style={{ color: 'var(--text-3)', background: 'var(--bg-surface)' }}
                                >
                                    <svg width={8} height={8} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="3" strokeLinecap="round">
                                        <path d="M18 6L6 18M6 6l12 12"/>
                                    </svg>
                                </button>
                            )}
                        </div>

                        <div className="flex flex-wrap gap-1">
                            {statusFiltros.map(f => {
                                const ativo = (filtros.status_v2 ?? '') === f.value;
                                return (
                                    <button
                                        key={f.value}
                                        onClick={() => filtrarStatus(f.value)}
                                        className="rounded-full px-2.5 py-1 text-[10px] font-medium transition-colors"
                                        style={ativo
                                            ? { background: 'var(--accent)', color: 'var(--accent-contrast)' }
                                            : { background: 'var(--bg-surface-2)', color: 'var(--text-3)' }
                                        }
                                    >
                                        {f.label}
                                    </button>
                                );
                            })}
                        </div>
                    </div>

                    {/* Lista */}
                    <div className={telaFixa ? 'scrollbar-stable flex-1 overflow-y-auto overscroll-contain' : 'flex-1'}>
                        {conversas.data.length === 0 ? (
                            <div className="flex h-full min-h-[40vh] flex-col items-center justify-center gap-2 px-6 text-center">
                                <svg width={32} height={32} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1" strokeLinecap="round" strokeLinejoin="round" style={{ color: 'var(--text-3)' }}>
                                    <path d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/>
                                </svg>
                                <p className="text-xs font-medium text-primary">
                                    {busca ? 'Nenhum resultado' : 'Nenhuma conversa'}
                                </p>
                                <p className="text-[11px]" style={{ color: 'var(--text-3)' }}>
                                    {busca ? `Nada encontrado para "${busca}"` : 'Inicie um atendimento ou aguarde novas mensagens.'}
                                </p>
                                {!busca && (
                                    <button type="button" onClick={() => setShowModalNova(true)} className="btn-primary mt-2 min-h-11 text-xs">
                                        Iniciar conversa
                                    </button>
                                )}
                            </div>
                        ) : (
                            <InfiniteScroll
                                data="conversas"
                                buffer={400}
                                preserveUrl
                                onlyNext
                                loading={() => (
                                    <div className="flex justify-center px-3 py-4">
                                        <span className="h-4 w-4 animate-spin rounded-full border-2 border-current border-t-transparent" style={{ color: 'var(--text-3)' }} />
                                    </div>
                                )}
                            >
                                {conversas.data.map(c => {
                                    const ativo = selecionada?.id === c.id;
                                    return (
                                        <button
                                            key={c.id}
                                            onClick={() => selecionar(c)}
                                            className="table-row-hover w-full px-3 py-3 text-left"
                                            style={{
                                                borderBottom: '1px solid var(--border)',
                                                background: ativo ? 'var(--accent-light)' : 'transparent',
                                                borderLeft: `3px solid ${ativo ? 'var(--accent)' : 'transparent'}`,
                                            }}
                                        >
                                            <div className="flex items-center gap-3">
                                                <Avatar name={nomeDe(c)} placeholder={!nomeRealDe(c)} />
                                                <div className="min-w-0 flex-1">
                                                    <div className="flex items-center justify-between gap-1">
                                                        <p className="truncate text-[13px] font-semibold text-primary">{nomeDe(c)}</p>
                                                        <span className="shrink-0 text-[10px]" style={{ color: 'var(--text-3)' }}>
                                                            {fmtRelativo(c.ultima_mensagem_em)}
                                                        </span>
                                                    </div>
                                                    <div className="mt-0.5 flex items-center justify-between gap-1">
                                                        <p className="truncate text-[11px]" style={{ color: 'var(--text-3)' }}>
                                                            {previewDe(c)}
                                                        </p>
                                                        <StatusBadge status={c.status_v2} />
                                                    </div>
                                                </div>
                                            </div>
                                        </button>
                                    );
                                })}
                            </InfiniteScroll>
                        )}
                    </div>
                </div>

                {/* ── Painel direito — chat ────────────────────────────────── */}
                {selecionada ? (
                    <div className={`flex flex-1 flex-col min-w-0 ${showChat ? 'flex' : 'hidden md:flex'}`}>

                        {/* Chat header */}
                        <div
                            className="flex h-16 shrink-0 items-center justify-between gap-2 pl-1 pr-3 sm:gap-3 sm:px-4 md:pl-4"
                            style={{ background: 'var(--chat-panel)', borderBottom: '1px solid var(--border)' }}
                        >
                            <div className="flex min-w-0 items-center gap-1 sm:gap-3">
                                <button
                                    className="flex h-11 w-10 shrink-0 items-center justify-center rounded-full transition-colors hover:bg-surface-2 md:hidden"
                                    style={{ color: 'var(--text-1)' }}
                                    onClick={() => setShowChat(false)}
                                    aria-label="Voltar"
                                >
                                    <svg width={22} height={22} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                                        <path d="M19 12H5M12 19l-7-7 7-7"/>
                                    </svg>
                                </button>

                                <Avatar name={nomeDe(selecionada)} placeholder={!nomeRealDe(selecionada)} />
                                <span className="w-1.5 shrink-0 sm:hidden" />

                                <div className="min-w-0">
                                    <div className="flex min-w-0 items-center gap-1.5">
                                        <p className="truncate text-[16px] font-semibold leading-5 text-primary">{nomeDe(selecionada)}</p>
                                        <button
                                            type="button"
                                            onClick={() => setShowRenomear(true)}
                                            title={nomeRealDe(selecionada) ? 'Editar nome do contato' : 'Adicionar nome ao contato'}
                                            aria-label={nomeRealDe(selecionada) ? 'Editar nome do contato' : 'Adicionar nome ao contato'}
                                            className="flex h-7 shrink-0 items-center gap-1 rounded-md px-1.5 text-[10px] font-medium transition-colors hover:bg-surface-2"
                                            style={{ color: nomeRealDe(selecionada) ? 'var(--text-3)' : 'var(--jade)' }}
                                        >
                                            <svg width={12} height={12} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
                                            {!nomeRealDe(selecionada) && <span className="hidden lg:inline">Adicionar nome</span>}
                                        </button>
                                    </div>
                                    <div className="flex items-center gap-1.5">
                                        <p className="text-[12.5px] leading-4" style={{ color: dotColor }}>
                                            {STATUS_LABEL[selecionada.status_v2]}
                                        </p>
                                        <span className="hidden text-[12.5px] leading-4 sm:inline" style={{ color: 'var(--text-3)' }}>· {formatarTelefone(selecionada.telefone_cliente)}</span>
                                    </div>
                                </div>
                            </div>

                            <div className="flex gap-2 shrink-0">
                                {!emAtendimento && selecionada.status_v2 !== 'encerrada' && (
                                    <button
                                        onClick={() => assumir()}
                                        disabled={assumindo}
                                        className="min-h-9 rounded-full px-3 py-1.5 text-xs font-semibold text-(--accent-contrast) transition-all hover:brightness-110 disabled:opacity-50 sm:px-4"
                                        style={{ background: 'var(--accent)' }}
                                    >
                                        {assumindo ? '…' : 'Assumir'}
                                    </button>
                                )}
                                {emAtendimento && (
                                    <button
                                        onClick={devolver}
                                        className="min-h-9 rounded-full px-3 py-1.5 text-xs font-semibold transition-colors sm:px-4"
                                        style={{ background: 'var(--jade-light)', border: '1px solid rgba(0,168,132,0.25)', color: 'var(--jade)' }}
                                    >
                                        <span className="sm:hidden">Bot</span>
                                        <span className="hidden sm:inline">Devolver ao bot</span>
                                    </button>
                                )}
                            </div>
                        </div>

                        {/* Mensagens */}
                        <div
                            ref={chatRef}
                            className="scrollbar-stable flex-1 overflow-y-auto overscroll-contain px-4 pb-3 pt-1 sm:px-[6%] lg:px-[8%]"
                            style={{ background: 'var(--chat-bg)' }}
                        >
                            {carregando ? (
                                <div className="flex h-full items-center justify-center">
                                    <div className="flex gap-1.5">
                                        {[0,1,2].map(i => (
                                            <span key={i} className="h-2 w-2 rounded-full animate-bounce" style={{ background: 'var(--text-3)', animationDelay: `${i * 0.15}s` }} />
                                        ))}
                                    </div>
                                </div>
                            ) : mensagens.length === 0 ? (
                                <div className="flex h-full items-center justify-center">
                                    <p className="text-sm" style={{ color: 'var(--text-3)' }}>Nenhuma mensagem ainda.</p>
                                </div>
                            ) : (
                                <>
                                    {mensagens.map((m, i) => {
                                        const anterior = mensagens[i - 1];
                                        const novoDia = !anterior || chaveDia(anterior.enviada_em) !== chaveDia(m.enviada_em);
                                        return (
                                            <div key={m.id}>
                                                {novoDia && <ChipCentral>{fmtDia(m.enviada_em)}</ChipCentral>}
                                                <Bubble msg={m} prevRemetente={novoDia ? undefined : anterior?.remetente} />
                                            </div>
                                        );
                                    })}
                                    {selecionada.status_v2 === 'aguardando_humano' && (
                                        <ChipCentral tom="aviso">O bot passou esta conversa para a sua equipe</ChipCentral>
                                    )}
                                </>
                            )}
                        </div>

                        {/* Input */}
                        <form
                            onSubmit={enviar}
                            className="flex shrink-0 items-end gap-2 px-2 pb-[max(0.5rem,env(safe-area-inset-bottom))] pt-2 sm:gap-2.5 sm:px-4 sm:py-2.5"
                            style={{ background: 'var(--chat-bg)' }}
                        >
                            <textarea
                                aria-label="Mensagem"
                                value={data.conteudo}
                                onChange={e => setData('conteudo', e.target.value)}
                                onKeyDown={e => {
                                    if (e.key === 'Enter' && !e.shiftKey) {
                                        e.preventDefault();
                                        enviar(e as unknown as React.FormEvent);
                                    }
                                }}
                                placeholder={emAtendimento ? 'Mensagem' : 'Responder e assumir'}
                                rows={1}
                                className="min-h-11 flex-1 resize-none rounded-[22px] px-4 py-[11px] text-[15px] focus:outline-hidden"
                                style={{
                                    background: 'var(--chat-input)',
                                    border: 'none',
                                    boxShadow: 'var(--chat-shadow)',
                                    color: 'var(--chat-text)',
                                    maxHeight: '120px',
                                    lineHeight: '1.4',
                                }}
                                onInput={e => {
                                    const el = e.currentTarget;
                                    el.style.height = 'auto';
                                    el.style.height = Math.min(el.scrollHeight, 120) + 'px';
                                }}
                            />
                            <button
                                type="submit"
                                disabled={processing || assumindo || !data.conteudo.trim()}
                                aria-label="Enviar mensagem"
                                className="flex h-11 w-11 shrink-0 items-center justify-center rounded-full transition-all hover:brightness-110 disabled:cursor-default"
                                style={{ background: 'var(--jade)', color: '#fff', opacity: data.conteudo.trim() || processing || assumindo ? 1 : 0.55 }}
                            >
                                {(processing || assumindo)
                                    ? <span className="h-4 w-4 rounded-full border-2 border-white/40 border-t-white animate-spin" />
                                    : <SendIcon />
                                }
                            </button>
                        </form>
                    </div>
                ) : (
                    <div className="hidden md:flex flex-1 items-center justify-center flex-col gap-3" style={{ background: 'var(--chat-bg)' }}>
                        <div
                            className="flex h-16 w-16 items-center justify-center rounded-full"
                            style={{ background: 'var(--bg-surface)', border: '1px solid var(--border)' }}
                        >
                            <svg width={28} height={28} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.25" strokeLinecap="round" strokeLinejoin="round" style={{ color: 'var(--text-3)' }}>
                                <path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/>
                            </svg>
                        </div>
                        <div className="text-center">
                            <p className="text-base font-medium text-primary">Selecione uma conversa</p>
                            <p className="mt-0.5 text-sm" style={{ color: 'var(--text-3)' }}>O histórico aparece aqui</p>
                        </div>
                    </div>
                )}
            </div>

            {showModalNova && (
                <NovaConversaModal
                    initialTelefone={new URLSearchParams(window.location.search).get('telefone') ?? ''}
                    onClose={() => setShowModalNova(false)}
                />
            )}

            {showRenomear && selecionada && (
                <RenomearContatoModal
                    conversa={selecionada}
                    onClose={() => setShowRenomear(false)}
                    onSaved={nome => {
                        setSelecionada(atual => atual ? {
                            ...atual,
                            cliente: atual.cliente
                                ? { ...atual.cliente, nome }
                                : { id: 0, nome, telefone: atual.telefone_cliente },
                        } : null);
                    }}
                />
            )}
        </AppLayout>
    );
}
