import { useEffect, useRef, useState } from 'react';

export interface MetaInfo {
    disponivel: boolean;
    app_id: string | null;
    config_id: string | null;
    graph_version: string;
    ativo: boolean;
    display_phone: string | null;
}

declare global {
    interface Window {
        FB?: {
            init: (opts: Record<string, unknown>) => void;
            login: (cb: (resp: { authResponse?: { code?: string } }) => void, opts: Record<string, unknown>) => void;
        };
        fbAsyncInit?: () => void;
    }
}

const EVENTOS_FIM = ['FINISH', 'FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING'];

const csrf = () => (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content ?? '';

async function postar(url: string, corpo?: Record<string, string>) {
    const res = await fetch(url, {
        method: 'POST',
        credentials: 'include',
        headers: {
            'X-CSRF-TOKEN': csrf(),
            'X-Requested-With': 'XMLHttpRequest',
            Accept: 'application/json',
            'Content-Type': 'application/json',
        },
        body: corpo ? JSON.stringify(corpo) : undefined,
    });
    return res.json();
}

/** Conexão com a API oficial da Meta (Embedded Signup com coexistência). */
export default function MetaCloudCard({ meta, admin }: { meta: MetaInfo; admin: boolean }) {
    const [ativo, setAtivo] = useState(meta.ativo);
    const [telefone, setTelefone] = useState(meta.display_phone);
    const [carregando, setCarregando] = useState(false);
    const [erro, setErro] = useState('');
    const sessao = useRef<{ waba_id?: string; phone_number_id?: string }>({});

    // O Embedded Signup avisa o waba_id e o phone_number_id por postMessage.
    useEffect(() => {
        const ouvir = (e: MessageEvent) => {
            if (typeof e.origin !== 'string' || !e.origin.endsWith('facebook.com')) return;
            try {
                const dados = typeof e.data === 'string' ? JSON.parse(e.data) : e.data;
                // FINISH: número novo. FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING: coexistência
                // (número que continua no app do celular). Nesse caso o phone_number_id pode
                // não vir; o servidor descobre o número pela conta (waba_id).
                if (dados?.type === 'WA_EMBEDDED_SIGNUP' && EVENTOS_FIM.includes(dados.event) && dados.data?.waba_id) {
                    sessao.current = { waba_id: dados.data.waba_id, phone_number_id: dados.data.phone_number_id };
                }
            } catch {
                // mensagem de outro tipo
            }
        };
        window.addEventListener('message', ouvir);
        return () => window.removeEventListener('message', ouvir);
    }, []);

    const carregarSdk = () =>
        new Promise<void>((resolve, reject) => {
            if (window.FB) return resolve();
            window.fbAsyncInit = () => {
                window.FB?.init({ appId: meta.app_id, autoLogAppEvents: true, xfbml: false, version: meta.graph_version });
                resolve();
            };
            const s = document.createElement('script');
            s.src = 'https://connect.facebook.net/pt_BR/sdk.js';
            s.async = true;
            s.defer = true;
            s.crossOrigin = 'anonymous';
            s.onerror = () => reject(new Error('sdk'));
            document.body.appendChild(s);
        });

    const conectar = async () => {
        setErro('');
        setCarregando(true);
        sessao.current = {};
        try {
            await carregarSdk();
            window.FB!.login(
                (resp) => {
                    const code = resp.authResponse?.code;
                    if (!code) {
                        setErro('A conexão foi cancelada. Quando quiser, é só tentar de novo.');
                        setCarregando(false);
                        return;
                    }
                    // Dá um instante para o evento com os ids chegar.
                    setTimeout(async () => {
                        const { waba_id, phone_number_id } = sessao.current;
                        if (!waba_id) {
                            setErro('Não recebemos os dados do seu número. Tente conectar de novo.');
                            setCarregando(false);
                            return;
                        }
                        try {
                            const json = await postar(route('tenant.whatsapp.meta.conectar'), {
                                code,
                                waba_id,
                                ...(phone_number_id ? { phone_number_id } : {}),
                            });
                            if (json.ok) {
                                setAtivo(true);
                                setTelefone(json.display_phone ?? null);
                            } else {
                                setErro(json.erro ?? 'Não foi possível concluir a conexão.');
                            }
                        } catch {
                            setErro('Erro de conexão. Tente novamente.');
                        }
                        setCarregando(false);
                    }, 800);
                },
                {
                    config_id: meta.config_id,
                    response_type: 'code',
                    override_default_response_type: true,
                    // Embedded Signup v4: a versão e os produtos vêm da configuração
                    // (config_id) criada no Login do Facebook para Empresas. featureType
                    // liga a tela de coexistência com o app WhatsApp Business.
                    extras: { setup: {}, featureType: 'whatsapp_business_app_onboarding' },
                },
            );
        } catch {
            setErro('Não foi possível carregar o Facebook. Verifique sua internet e tente de novo.');
            setCarregando(false);
        }
    };

    const voltar = async () => {
        setErro('');
        setCarregando(true);
        try {
            const json = await postar(route('tenant.whatsapp.meta.desconectar'));
            if (json.ok) {
                setAtivo(false);
                setTelefone(null);
                window.location.reload();
            } else {
                setErro('Não foi possível voltar agora. Tente novamente.');
            }
        } catch {
            setErro('Erro de conexão. Tente novamente.');
        }
        setCarregando(false);
    };

    return (
        <div className="card mt-6 p-6" data-testid="meta-cloud-card">
            <h3 className="text-base font-semibold text-primary">API oficial do WhatsApp (Meta)</h3>
            {ativo ? (
                <>
                    <p className="mt-2 text-sm" style={{ color: 'var(--text-2)' }}>
                        Conectado{telefone ? ` ao número ${telefone}` : ''}. As mensagens saem pela API oficial da Meta.
                    </p>
                    {admin && (
                        <button type="button" onClick={voltar} disabled={carregando} className="mt-4 min-h-11 text-sm font-medium" style={{ color: 'var(--text-3)' }}>
                            {carregando ? 'Voltando…' : 'Voltar para a conexão por QR Code'}
                        </button>
                    )}
                </>
            ) : (
                <>
                    <p className="mt-2 text-sm" style={{ color: 'var(--text-2)' }}>
                        Use o número do seu WhatsApp Business pela conexão oficial da Meta, sem desconectar o aplicativo do celular.
                    </p>
                    {meta.disponivel ? (
                        admin ? (
                            <button type="button" onClick={conectar} disabled={carregando} className="btn-primary mt-4">
                                {carregando ? 'Conectando…' : 'Conectar com a API oficial da Meta'}
                            </button>
                        ) : (
                            <p className="mt-3 text-sm" style={{ color: 'var(--text-3)' }}>Somente o administrador pode conectar.</p>
                        )
                    ) : (
                        <>
                            <button type="button" disabled className="btn-primary mt-4 opacity-50" aria-disabled="true">
                                Conectar com a API oficial da Meta
                            </button>
                            <p className="mt-2 text-xs" style={{ color: 'var(--text-3)' }}>Disponível após a aprovação da Meta.</p>
                        </>
                    )}
                </>
            )}
            {erro && <p className="mt-3 text-sm" role="alert" style={{ color: '#f87171' }}>{erro}</p>}
        </div>
    );
}
