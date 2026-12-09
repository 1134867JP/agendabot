import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import EmptyState from '@/Components/UI/EmptyState';
import { useConfirm } from '@/hooks/useConfirm';
import { PageProps, PaginatedData } from '@/types';

interface ErroFrontend {
    id: number;
    origem: 'react' | 'janela' | 'promessa';
    mensagem: string;
    stack: string | null;
    componente_stack: string | null;
    url: string | null;
    user_agent: string | null;
    tenant: string | null;
    ocorrencias: number;
    primeira_em: string;
    ultima_em: string;
    resolvido_em: string | null;
}

interface Props extends PageProps {
    erros: PaginatedData<ErroFrontend>;
    situacao: 'abertos' | 'resolvidos';
    resumo: { abertos: number; ultimas_24h: number };
}

const ORIGEM: Record<ErroFrontend['origem'], string> = {
    react: 'Tela quebrou',
    janela: 'Erro de script',
    promessa: 'Promessa rejeitada',
};

const quando = (iso: string) => new Date(iso).toLocaleString('pt-BR', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' });

function navegador(ua: string | null): string {
    if (!ua) return '—';
    const so = /iPhone|iPad/.test(ua) ? 'iOS' : /Android/.test(ua) ? 'Android' : /Windows/.test(ua) ? 'Windows' : /Mac OS/.test(ua) ? 'macOS' : 'Linux';
    const nav = /Edg\//.test(ua) ? 'Edge' : /SamsungBrowser/.test(ua) ? 'Samsung' : /Chrome\//.test(ua) ? 'Chrome' : /Firefox\//.test(ua) ? 'Firefox' : /Safari\//.test(ua) ? 'Safari' : 'Outro';
    return `${nav} · ${so}`;
}

function LinhaErro({ erro }: { erro: ErroFrontend }) {
    const [aberto, setAberto] = useState(false);
    const { confirm, modal } = useConfirm();

    const apagar = async () => {
        if (await confirm({ title: 'Apagar este erro?', message: 'Se acontecer de novo, ele volta como novo.', confirmLabel: 'Apagar', variant: 'danger' })) {
            router.delete(route('superadmin.erros-frontend.destroy', erro.id), { preserveScroll: true });
        }
    };

    return (
        <li className="card p-4">
            {modal}
            <div className="flex items-start justify-between gap-3">
                <button type="button" onClick={() => setAberto(v => !v)} className="min-w-0 flex-1 text-left" aria-expanded={aberto}>
                    <div className="flex flex-wrap items-center gap-2">
                        <span className={`badge ${erro.origem === 'react' ? 'badge-red' : 'badge-amber'}`}>{ORIGEM[erro.origem]}</span>
                        <span className="badge badge-gray">{erro.ocorrencias}×</span>
                        {erro.tenant && <span className="text-xs" style={{ color: 'var(--text-3)' }}>{erro.tenant}</span>}
                    </div>
                    <p className="mt-2 break-words font-mono text-sm text-primary">{erro.mensagem}</p>
                    <p className="mt-1 text-xs" style={{ color: 'var(--text-3)' }}>
                        {erro.url ?? '—'} · {navegador(erro.user_agent)} · última {quando(erro.ultima_em)} · primeira {quando(erro.primeira_em)}
                    </p>
                </button>
                <div className="flex shrink-0 gap-2">
                    {!erro.resolvido_em && (
                        <button type="button" onClick={() => router.patch(route('superadmin.erros-frontend.resolver', erro.id), {}, { preserveScroll: true })} className="btn-secondary min-h-10 px-3 text-xs">
                            Resolvido
                        </button>
                    )}
                    <button type="button" onClick={apagar} className="btn-secondary min-h-10 px-3 text-xs" style={{ color: 'var(--danger-text)' }}>
                        Apagar
                    </button>
                </div>
            </div>
            {aberto && (
                <div className="mt-3 space-y-3">
                    {erro.stack && <pre className="max-h-72 overflow-auto rounded-lg p-3 text-xs" style={{ background: 'var(--bg-app)', color: 'var(--text-2)' }}>{erro.stack}</pre>}
                    {erro.componente_stack && (
                        <pre className="max-h-48 overflow-auto rounded-lg p-3 text-xs" style={{ background: 'var(--bg-app)', color: 'var(--text-3)' }}>{erro.componente_stack.trim()}</pre>
                    )}
                    {erro.user_agent && <p className="break-all text-xs" style={{ color: 'var(--text-3)' }}>{erro.user_agent}</p>}
                </div>
            )}
        </li>
    );
}

export default function ErrosFrontend({ erros, situacao, resumo }: Props) {
    return (
        <AppLayout title="Erros do navegador" subtitle="Falhas de JavaScript que os usuários encontraram, agrupadas">
            <Head title="Erros do navegador" />

            <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                <div className="flex gap-2" role="tablist">
                    {(['abertos', 'resolvidos'] as const).map(s => (
                        <Link
                            key={s}
                            href={route('superadmin.erros-frontend.index', s === 'abertos' ? {} : { situacao: s })}
                            className={situacao === s ? 'btn-primary min-h-10 px-3 text-sm' : 'btn-secondary min-h-10 px-3 text-sm'}
                            role="tab"
                            aria-selected={situacao === s}
                            preserveScroll
                        >
                            {s === 'abertos' ? `Abertos (${resumo.abertos})` : 'Resolvidos'}
                        </Link>
                    ))}
                </div>
                <p className="text-sm" style={{ color: 'var(--text-3)' }}>{resumo.ultimas_24h} com ocorrência nas últimas 24h</p>
            </div>

            {erros.data.length === 0 ? (
                <div className="card overflow-hidden">
                    <EmptyState
                        title={situacao === 'abertos' ? 'Nenhum erro aberto' : 'Nada resolvido ainda'}
                        description="Erros de JavaScript no painel, no login e na página de agendamento aparecem aqui, agrupados."
                    />
                </div>
            ) : (
                <ul className="space-y-3">
                    {erros.data.map(erro => <LinhaErro key={erro.id} erro={erro} />)}
                </ul>
            )}

            {erros.last_page > 1 && (
                <nav className="mt-4 flex flex-wrap gap-1" aria-label="Páginas">
                    {erros.links.map((l, i) => l.url ? (
                        <Link key={i} href={l.url} preserveScroll className={`rounded-lg px-3 py-1.5 text-sm ${l.active ? 'btn-primary' : 'btn-secondary'}`} dangerouslySetInnerHTML={{ __html: l.label }} />
                    ) : (
                        <span key={i} className="px-3 py-1.5 text-sm opacity-50" dangerouslySetInnerHTML={{ __html: l.label }} />
                    ))}
                </nav>
            )}
        </AppLayout>
    );
}
