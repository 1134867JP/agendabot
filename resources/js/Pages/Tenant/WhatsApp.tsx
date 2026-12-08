import { Head, usePage } from '@inertiajs/react';
import { useState, useEffect, useRef } from 'react';
import ConfiguracoesLayout from '@/Layouts/ConfiguracoesLayout';
import MetaCloudCard, { MetaInfo } from '@/Components/MetaCloudCard';
import { PageProps, Tenant } from '@/types';
import { formatarTelefone } from '@/lib/telefone';

interface BackupInfo {
    arquivo: string;
    tamanho: number;
    criado_em: string;
    url: string;
}

interface Props extends PageProps {
    tenant: Tenant;
    ultimo_backup: BackupInfo | null;
    meta: MetaInfo;
}

export default function WhatsAppPage({ tenant, ultimo_backup, meta }: Props) {
    const { tenantPapel } = usePage<PageProps<{ tenantPapel?: string | null }>>().props;
    const [conectado, setConectado] = useState(tenant.whatsapp_conectado);
    const [qrcode, setQrcode] = useState<string | null>(null);
    const [qrExpirado, setQrExpirado] = useState(false);
    const [loading, setLoading] = useState(false);
    const [desconectando, setDesconectando] = useState(false);
    const [confirmarDesconectar, setConfirmarDesconectar] = useState(false);
    const [erro, setErro] = useState('');
    const [sucesso, setSucesso] = useState('');
    const [ultimoBackup, setUltimoBackup] = useState<BackupInfo | null>(ultimo_backup);
    // Conexão sem QR (código de 8 letras digitado no próprio celular).
    const [pedirNumero, setPedirNumero] = useState(false);
    const [numero, setNumero] = useState(formatarTelefone(tenant.telefone_whatsapp ?? ''));
    const [codigo, setCodigo] = useState<string | null>(null);
    const [erroCodigo, setErroCodigo] = useState('');
    const [gerandoCodigo, setGerandoCodigo] = useState(false);
    const [codigoCopiado, setCodigoCopiado] = useState(false);
    const noCelular = typeof window !== 'undefined' && window.matchMedia?.('(max-width: 768px), (pointer: coarse)').matches;
    const pollingRef = useRef<ReturnType<typeof setInterval> | null>(null);
    const expiryRef = useRef<ReturnType<typeof setTimeout> | null>(null);

    // O QR da Evolution API expira em ~60s; depois disso é preciso gerar um novo.
    const QR_TTL_MS = 60_000;

    const stopPolling = () => {
        if (pollingRef.current) clearInterval(pollingRef.current);
        pollingRef.current = null;
    };

    const verificarStatus = async () => {
        try {
            const res = await fetch(route('tenant.whatsapp.status'), {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });
            const json = await res.json();
            if (json.status === 'open') {
                setConectado(true);
                setQrcode(null);
                setCodigo(null);
                setPedirNumero(false);
            } else {
                setConectado(false);
            }
        } catch {
            // silently ignore
        }
    };

    // Polling com backoff: rápido (3s) enquanto o QR está aberto aguardando a
    // leitura; lento (30s) no restante do tempo, apenas para detectar desconexão.
    useEffect(() => {
        const intervalo = qrcode || codigo ? 3000 : 30000;
        pollingRef.current = setInterval(verificarStatus, intervalo);
        return () => stopPolling();
    // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [qrcode, codigo]);

    // Marca o QR como expirado após o TTL para oferecer regeneração.
    useEffect(() => {
        if (expiryRef.current) clearTimeout(expiryRef.current);
        if (qrcode && !qrExpirado) {
            expiryRef.current = setTimeout(() => setQrExpirado(true), QR_TTL_MS);
        }
        return () => { if (expiryRef.current) clearTimeout(expiryRef.current); };
    }, [qrcode, qrExpirado]);

    const desconectar = async () => {
        setDesconectando(true);
        setErro('');
        setSucesso('');
        setConfirmarDesconectar(false);
        try {
            const csrf = (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content;
            const res = await fetch(route('tenant.whatsapp.desconectar'), {
                method: 'POST',
                credentials: 'include',
                headers: {
                    'X-CSRF-TOKEN': csrf ?? '',
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
            });
            const json = await res.json();
            if (json.ok) {
                setConectado(false);
                setUltimoBackup(json.backup);
                setSucesso(`Backup criado. ${json.limpeza?.conversas ?? 0} conversas e ${json.limpeza?.mensagens ?? 0} mensagens foram removidas deste painel.`);

                const download = document.createElement('a');
                download.href = json.backup.url;
                download.download = json.backup.arquivo;
                document.body.appendChild(download);
                download.click();
                download.remove();
            } else {
                if (json.desconectado) setConectado(false);
                setErro(json.erro ?? 'Não foi possível desconectar. Tente novamente.');
            }
        } catch {
            setErro('Erro de conexão. Tente novamente.');
        } finally {
            setDesconectando(false);
        }
    };

    const conectar = async () => {
        setErro('');
        setSucesso('');
        setLoading(true);
        setQrExpirado(false);
        try {
            const res = await fetch(route('tenant.whatsapp.qrcode'), {
                credentials: 'include',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
            });
            const json = await res.json();
            if (json.connected) {
                setConectado(true);
                setQrcode(null);
            } else if (json.qrcode) {
                setQrcode(json.qrcode);
            } else {
                setErro(json.erro ?? 'Não foi possível gerar o QR Code. Tente novamente em alguns instantes.');
            }
        } catch {
            setErro('Erro de conexão. Verifique sua internet e tente novamente.');
        } finally {
            setLoading(false);
        }
    };

    const gerarCodigo = async () => {
        setErroCodigo('');
        setCodigoCopiado(false);
        setGerandoCodigo(true);
        try {
            const csrf = (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content;
            const res = await fetch(route('tenant.whatsapp.codigo'), {
                method: 'POST',
                credentials: 'include',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf ?? '',
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
                body: JSON.stringify({ telefone: numero }),
            });
            const json = await res.json().catch(() => ({}));
            if (json.connected) {
                setConectado(true);
                setPedirNumero(false);
                setCodigo(null);
            } else if (json.codigo) {
                setCodigo(json.codigo);
            } else if (res.status === 429) {
                setErroCodigo('Muitas tentativas seguidas. Espere um minuto e tente de novo.');
            } else {
                setErroCodigo(json.erro ?? 'Não foi possível gerar o código. Tente novamente em alguns instantes.');
            }
        } catch {
            setErroCodigo('Erro de conexão. Verifique sua internet e tente novamente.');
        } finally {
            setGerandoCodigo(false);
        }
    };

    const copiarCodigo = async () => {
        if (!codigo) return;
        try {
            await navigator.clipboard.writeText(codigo.replace('-', ''));
            setCodigoCopiado(true);
        } catch {
            setCodigoCopiado(false);
        }
    };

    const fecharCodigo = () => {
        setPedirNumero(false);
        setCodigo(null);
        setErroCodigo('');
    };

    if (meta.ativo) {
        return (
            <ConfiguracoesLayout title="WhatsApp" subtitle="Conexão oficial com a Meta">
                <Head title="WhatsApp" />
                <div className="mx-auto max-w-lg">
                    <MetaCloudCard meta={meta} admin={tenantPapel === 'admin'} />
                </div>
            </ConfiguracoesLayout>
        );
    }

    return (
        <ConfiguracoesLayout title="WhatsApp" subtitle="Conecte seu número para centralizar mensagens e atendimentos">
            <Head title="WhatsApp" />

            <div className="mx-auto max-w-lg">
                {/* Status card */}
                <div className="card p-8 text-center">
                    {/* Status indicator */}
                    <div className="mb-6 flex flex-col items-center gap-3">
                        <div
                            className="flex h-20 w-20 items-center justify-center rounded-full transition-colors"
                            style={{ background: conectado ? 'rgba(110,231,183,0.1)' : 'var(--bg-surface-2)', border: '1px solid var(--border)' }}
                        >
                            <svg width="40" height="40" viewBox="0 0 24 24" fill="none">
                                <path
                                    d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347z"
                                    fill={conectado ? 'var(--emerald)' : 'var(--text-3)'}
                                />
                                <path
                                    d="M12 2C6.48 2 2 6.48 2 12c0 1.793.478 3.476 1.315 4.93L2 22l5.23-1.298A9.953 9.953 0 0012 22c5.52 0 10-4.48 10-10S17.52 2 12 2zm0 18a8 8 0 01-4.065-1.107l-.291-.173-3.011.748.792-2.944-.19-.302A7.97 7.97 0 014 12c0-4.418 3.582-8 8-8s8 3.582 8 8-3.582 8-8 8z"
                                    fill={conectado ? 'var(--emerald)' : 'var(--text-3)'}
                                />
                            </svg>
                        </div>

                        <div>
                            <h2
                                className="text-xl font-semibold text-primary"
                                style={{ fontFamily: 'Instrument Serif, Georgia, serif' }}
                            >
                                {conectado ? 'WhatsApp conectado' : 'WhatsApp desconectado'}
                            </h2>
                            <p className="mt-1 text-sm" style={{ color: 'var(--text-3)' }}>
                                {conectado
                                    ? 'Seu estabelecimento está recebendo agendamentos via WhatsApp.'
                                    : 'Conecte seu WhatsApp para começar a receber agendamentos automaticamente.'}
                            </p>
                        </div>

                        {/* Status badge */}
                        <span className={`badge ${conectado ? 'badge-green' : 'badge-red'}`}>
                            <span className={`h-1.5 w-1.5 rounded-full ${conectado ? 'bg-emerald-500' : 'bg-red-400'}`} />
                            {conectado ? 'Conectado' : 'Desconectado'}
                        </span>
                    </div>

                    {/* Error */}
                    {erro && (
                        <div className="mb-4 rounded-lg px-4 py-3 text-sm text-red-400" style={{ background: 'rgba(239,68,68,0.08)', border: '1px solid rgba(239,68,68,0.2)' }}>
                            {erro}
                        </div>
                    )}

                    {sucesso && (
                        <div className="mb-4 rounded-lg px-4 py-3 text-sm" style={{ background: 'var(--jade-light)', border: '1px solid rgba(0,168,132,.25)', color: 'var(--jade)' }}>
                            {sucesso}
                        </div>
                    )}

                    {/* Action */}
                    {!conectado && noCelular && (
                        <>
                            <button
                                type="button"
                                onClick={() => setPedirNumero(true)}
                                className="btn-primary w-full justify-center py-3 text-base"
                                style={{ background: '#25D366', borderRadius: '0.75rem' }}
                            >
                                Conectar com código no celular
                            </button>
                            <p className="mt-2 text-xs" style={{ color: 'var(--text-3)' }}>
                                Está neste celular? Use o código: não precisa escanear nada.
                            </p>
                            <button type="button" onClick={conectar} disabled={loading} className="mt-3 min-h-11 text-sm font-medium" style={{ color: 'var(--text-2)' }}>
                                {loading ? 'Gerando QR Code…' : 'Prefiro escanear um QR Code'}
                            </button>
                        </>
                    )}

                    {!conectado && !noCelular && (
                        <button
                            onClick={conectar}
                            disabled={loading}
                            className="btn-primary w-full justify-center py-3 text-base"
                            style={{ background: '#25D366', borderRadius: '0.75rem' }}
                        >
                            {loading ? (
                                <>
                                    <svg className="h-4 w-4 animate-spin" fill="none" viewBox="0 0 24 24">
                                        <circle className="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" strokeWidth="4" />
                                        <path className="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" />
                                    </svg>
                                    Gerando QR Code…
                                </>
                            ) : (
                                'Conectar WhatsApp'
                            )}
                        </button>
                    )}

                    {!conectado && !noCelular && (
                        <button type="button" onClick={() => setPedirNumero(true)} className="mt-3 min-h-11 text-sm font-medium" style={{ color: 'var(--text-2)' }}>
                            Sem câmera à mão? Conectar com código
                        </button>
                    )}

                    {conectado && (
                        <div className="space-y-3">
                            <p className="text-sm" style={{ color: 'var(--text-3)' }}>
                                Os clientes já podem enviar mensagens para o seu número para agendar.
                            </p>
                            <button
                                onClick={() => setConfirmarDesconectar(true)}
                                disabled={desconectando}
                                className="btn-secondary w-full justify-center py-2.5 text-sm"
                                style={{ color: 'var(--red)', borderColor: 'rgba(239,68,68,0.3)' }}
                            >
                                {desconectando ? (
                                    <>
                                        <svg className="h-4 w-4 animate-spin" fill="none" viewBox="0 0 24 24">
                                            <circle className="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" strokeWidth="4" />
                                            <path className="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" />
                                        </svg>
                                        Desconectando…
                                    </>
                                ) : (
                                    <>
                                        <svg width={14} height={14} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                                            <path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4M16 17l5-5-5-5M21 12H9"/>
                                        </svg>
                                        Desconectar WhatsApp
                                    </>
                                )}
                            </button>
                        </div>
                    )}
                </div>

                {ultimoBackup && (
                    <div className="card mt-5 flex flex-col gap-4 p-4 text-left sm:flex-row sm:items-center sm:justify-between sm:p-5">
                        <div className="min-w-0">
                            <p className="text-sm font-semibold text-primary">Último backup das conversas</p>
                            <p className="mt-1 text-xs" style={{ color: 'var(--text-3)' }}>
                                {new Date(ultimoBackup.criado_em).toLocaleString('pt-BR')} · {(ultimoBackup.tamanho / 1024).toFixed(1)} KB
                            </p>
                            <p className="mt-1 truncate text-[11px]" style={{ color: 'var(--text-3)' }}>{ultimoBackup.arquivo}</p>
                        </div>
                        <a href={ultimoBackup.url} className="btn-secondary min-h-11 shrink-0 justify-center" download>
                            Baixar backup
                        </a>
                    </div>
                )}

                <div className="card mt-6 p-6">
                    <h3 className="mb-4 text-xs font-semibold uppercase tracking-wide" style={{ color: 'var(--text-3)' }}>
                        Como funciona
                    </h3>
                    <ol className="space-y-3">
                        {[
                            { n: '1', text: 'Conecte o WhatsApp do estabelecimento pelo QR Code ou pelo código de 8 letras, direto no celular.' },
                            { n: '2', text: 'Seus clientes mandam mensagem no seu WhatsApp normalmente, como se fosse falar com você.' },
                            { n: '3', text: 'O assistente inteligente responde automaticamente, pergunta o serviço, a data e o horário.' },
                            { n: '4', text: 'O agendamento aparece aqui no painel em tempo real.' },
                        ].map(item => (
                            <li key={item.n} className="flex items-start gap-3">
                                <span
                                    className="flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs font-bold text-primary"
                                    style={{ background: 'var(--accent)' }}
                                >
                                    {item.n}
                                </span>
                                <p className="pt-0.5 text-sm" style={{ color: 'var(--text-2)' }}>{item.text}</p>
                            </li>
                        ))}
                    </ol>
                </div>

                <MetaCloudCard meta={meta} admin={tenantPapel === 'admin'} />
            </div>

            {/* Modal de confirmação de desconexão */}
            {confirmarDesconectar && (
                <div className="fixed inset-0 z-50 flex items-end justify-center overflow-y-auto bg-black/50 backdrop-blur-xs sm:items-center sm:px-4 sm:py-6" role="dialog" aria-modal="true" aria-labelledby="desconectar-whatsapp-title">
                    <div className="max-h-[92dvh] w-full max-w-sm overflow-y-auto overscroll-contain rounded-t-2xl p-5 pb-[max(1.25rem,env(safe-area-inset-bottom))] shadow-2xl sm:rounded-2xl sm:p-7" style={{ background: 'var(--bg-surface)', border: '1px solid var(--border-strong)' }}>
                        <div className="mb-4 flex h-12 w-12 items-center justify-center rounded-full" style={{ background: 'rgba(239,68,68,0.1)' }}>
                            <svg width={22} height={22} viewBox="0 0 24 24" fill="none" stroke="var(--red)" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round">
                                <path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4M16 17l5-5-5-5M21 12H9"/>
                            </svg>
                        </div>
                        <h3 id="desconectar-whatsapp-title" className="mb-1 text-lg font-semibold" style={{ color: 'var(--text-1)', fontFamily: 'Instrument Serif, Georgia, serif' }}>
                            Desconectar WhatsApp?
                        </h3>
                        <p className="mb-3 text-sm" style={{ color: 'var(--text-3)' }}>
                            Antes de desconectar, o sistema salvará um backup privado em JSON. Depois, as conversas e mensagens serão removidas deste painel.
                        </p>
                        <p className="mb-6 text-xs" style={{ color: 'var(--text-3)' }}>
                            Os clientes e seus dados de relacionamento serão mantidos. Para voltar a atender, será necessário escanear um novo QR Code.
                        </p>
                        <div className="flex flex-col-reverse gap-3 sm:flex-row">
                            <button
                                type="button"
                                onClick={() => setConfirmarDesconectar(false)}
                                className="btn-secondary flex-1 justify-center"
                            >
                                Cancelar
                            </button>
                            <button
                                type="button"
                                onClick={desconectar}
                                disabled={desconectando}
                                className="btn-primary min-h-11 flex-1 justify-center"
                                style={{ background: 'var(--red)' }}
                            >
                                {desconectando ? 'Criando backup…' : 'Criar backup e desconectar'}
                            </button>
                        </div>
                    </div>
                </div>
            )}

            {/* QR Code Modal */}
            {qrcode && (
                <div className="fixed inset-0 z-50 flex items-end justify-center bg-black/65 p-2 sm:items-center sm:p-6" role="dialog" aria-modal="true" aria-labelledby="whatsapp-qr-title">
                    <div className="max-h-[calc(100dvh-1rem)] w-full max-w-sm overflow-y-auto overscroll-contain rounded-2xl p-5 pb-[max(1.25rem,env(safe-area-inset-bottom))] text-center shadow-2xl sm:p-7" style={{ background: 'var(--bg-surface)', border: '1px solid var(--border-strong)' }}>
                        <div className="mb-4 flex items-center justify-between">
                            <span className="text-xs font-semibold uppercase tracking-[0.14em]" style={{ color: 'var(--accent)' }}>WhatsApp</span>
                            <button
                                type="button"
                                onClick={() => { setQrcode(null); setQrExpirado(false); }}
                                className="flex h-10 w-10 items-center justify-center rounded-lg transition-colors hover:bg-(--bg-surface-2)"
                                style={{ color: 'var(--text-3)' }}
                                aria-label="Fechar QR Code"
                            >
                                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round">
                                    <path d="m6 6 12 12M18 6 6 18" />
                                </svg>
                            </button>
                        </div>
                        <h3 id="whatsapp-qr-title" className="text-2xl font-semibold text-primary" style={{ fontFamily: 'Instrument Serif, Georgia, serif' }}>
                            Conecte seu WhatsApp
                        </h3>
                        <p className="mx-auto mt-2 max-w-[18rem] text-sm leading-relaxed" style={{ color: 'var(--text-2)' }}>
                            No celular com WhatsApp, abra <strong className="font-semibold text-primary">Aparelhos conectados</strong> e toque em <strong className="font-semibold text-primary">Conectar um aparelho</strong>.
                        </p>
                        <div className="relative mx-auto mt-5 h-[min(66vw,17rem)] w-[min(66vw,17rem)] rounded-2xl bg-white p-2 shadow-lg">
                            <img
                                src={qrcode}
                                alt="QR Code"
                                className="h-full w-full rounded-xl object-contain"
                                style={{ filter: qrExpirado ? 'blur(4px)' : 'none' }}
                            />
                            {qrExpirado && (
                                <div className="absolute inset-0 flex flex-col items-center justify-center gap-1 rounded-2xl" style={{ background: 'rgba(0,0,0,0.62)' }}>
                                    <span className="text-sm font-medium text-white">QR Code expirado</span>
                                    <span className="text-xs" style={{ color: 'rgba(255,255,255,0.7)' }}>Gere um novo para conectar</span>
                                </div>
                            )}
                        </div>
                        {qrExpirado ? (
                            <button
                                type="button"
                                onClick={conectar}
                                disabled={loading}
                                className="btn-primary mt-4 w-full justify-center"
                                style={{ background: '#25D366', borderRadius: '0.75rem' }}
                            >
                                {loading ? 'Gerando…' : 'Gerar novo QR Code'}
                            </button>
                        ) : (
                            <div className="mt-4" role="status" aria-live="polite">
                                <div className="flex items-center justify-center gap-2 text-sm font-medium" style={{ color: 'var(--text-2)' }}>
                                    <span className="h-2 w-2 animate-pulse rounded-full" style={{ background: '#25D366' }} aria-hidden="true" />
                                    Aguardando leitura do QR
                                </div>
                                <p className="mt-1 text-xs" style={{ color: 'var(--text-3)' }}>Este código expira em cerca de 1 minuto.</p>
                            </div>
                        )}
                        <button
                            type="button"
                            onClick={() => { setQrcode(null); setQrExpirado(false); }}
                            className="mt-4 min-h-11 px-4 text-sm font-medium transition-colors hover:opacity-75"
                            style={{ color: 'var(--text-3)' }}
                        >
                            {qrExpirado ? 'Fechar' : 'Agora não'}
                        </button>
                    </div>
                </div>
            )}
            {/* Conexão por código */}
            {pedirNumero && (
                <div className="fixed inset-0 z-50 flex items-end justify-center bg-black/65 p-2 sm:items-center sm:p-6" role="dialog" aria-modal="true" aria-labelledby="whatsapp-codigo-title">
                    <div className="max-h-[calc(100dvh-1rem)] w-full max-w-sm overflow-y-auto overscroll-contain rounded-2xl p-5 pb-[max(1.25rem,env(safe-area-inset-bottom))] shadow-2xl sm:p-7" style={{ background: 'var(--bg-surface)', border: '1px solid var(--border-strong)' }}>
                        <div className="mb-4 flex items-center justify-between">
                            <span className="text-xs font-semibold uppercase tracking-[0.14em]" style={{ color: 'var(--accent)' }}>WhatsApp</span>
                            <button type="button" onClick={fecharCodigo} className="flex h-10 w-10 items-center justify-center rounded-lg transition-colors hover:bg-(--bg-surface-2)" style={{ color: 'var(--text-3)' }} aria-label="Fechar">
                                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round"><path d="m6 6 12 12M18 6 6 18" /></svg>
                            </button>
                        </div>
                        <h3 id="whatsapp-codigo-title" className="text-2xl font-semibold text-primary" style={{ fontFamily: 'Instrument Serif, Georgia, serif' }}>
                            {codigo ? 'Digite este código no WhatsApp' : 'Conectar com código'}
                        </h3>

                        {!codigo && (
                            <form
                                onSubmit={e => { e.preventDefault(); gerarCodigo(); }}
                                className="mt-4 space-y-3"
                            >
                                <label className="block">
                                    <span className="label mb-1">Número do WhatsApp que vai atender os clientes</span>
                                    <input
                                        className="input"
                                        type="tel"
                                        inputMode="tel"
                                        autoComplete="tel"
                                        placeholder="(54) 99999-9999"
                                        value={numero}
                                        onChange={e => setNumero(e.target.value)}
                                    />
                                </label>
                                {erroCodigo && <p className="text-sm text-red-400" role="alert">{erroCodigo}</p>}
                                <button type="submit" disabled={gerandoCodigo || numero.replace(/\D/g, '').length < 10} className="btn-primary w-full justify-center py-3" style={{ background: '#25D366', borderRadius: '0.75rem' }}>
                                    {gerandoCodigo ? 'Gerando código…' : 'Gerar código'}
                                </button>
                            </form>
                        )}

                        {codigo && (
                            <div className="mt-4 text-center">
                                <button type="button" onClick={copiarCodigo} className="w-full rounded-2xl px-4 py-5 font-mono text-3xl font-bold tracking-[0.2em] text-primary" style={{ background: 'var(--bg-surface-2)', border: '1px solid var(--border)' }} aria-label={`Código ${codigo}. Toque para copiar`}>
                                    {codigo}
                                </button>
                                <p className="mt-2 text-xs" style={{ color: 'var(--text-3)' }}>{codigoCopiado ? 'Código copiado.' : 'Toque no código para copiar.'}</p>
                                <ol className="mt-4 space-y-2 text-left text-sm" style={{ color: 'var(--text-2)' }}>
                                    <li>1. Abra o WhatsApp e vá em <strong className="text-primary">Aparelhos conectados</strong>.</li>
                                    <li>2. Toque em <strong className="text-primary">Conectar um aparelho</strong>.</li>
                                    <li>3. Escolha <strong className="text-primary">Conectar com número de telefone</strong> e digite o código.</li>
                                </ol>
                                <div className="mt-4 flex items-center justify-center gap-2 text-sm font-medium" role="status" aria-live="polite" style={{ color: 'var(--text-2)' }}>
                                    <span className="h-2 w-2 animate-pulse rounded-full" style={{ background: '#25D366' }} aria-hidden="true" />
                                    Aguardando a conexão
                                </div>
                                {erroCodigo && <p className="mt-2 text-sm text-red-400" role="alert">{erroCodigo}</p>}
                                <button type="button" onClick={gerarCodigo} disabled={gerandoCodigo} className="mt-3 min-h-11 text-sm font-medium" style={{ color: 'var(--text-3)' }}>
                                    {gerandoCodigo ? 'Gerando…' : 'O código expirou? Gerar outro'}
                                </button>
                            </div>
                        )}
                    </div>
                </div>
            )}
        </ConfiguracoesLayout>
    );
}
