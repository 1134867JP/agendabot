import { Head, router, useForm } from '@inertiajs/react';
import axios from 'axios';
import { useEffect, useMemo, useRef, useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import Modal from '@/Components/Modal';
import FormField from '@/Components/UI/FormField';
import { PageProps, PaginatedData } from '@/types';
import { formatarTelefone } from '@/lib/telefone';

interface Cliente {
    id: number;
    nome: string;
    telefone: string;
    agendamentos_count: number;
    created_at: string;
    mensagens_automaticas_desativadas_em: string | null;
    /** Só na aba "Sumidos". */
    ultima_visita?: string | null;
    reengajamento_enviado_em?: string | null;
}

interface Props extends PageProps {
    clientes: PaginatedData<Cliente>;
    filtros: { busca?: string; segmento?: string };
    resumo: { total: number; recorrentes: number; sem_agendamento: number; sumidos: number };
    reengajamento: { ativo: boolean; dias: number; pode_convidar: boolean };
}

const dataCurta = (iso: string) => new Date(iso).toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit', year: '2-digit' });

/** Convite já enviado depois da última visita (no máximo um por ausência). */
function jaConvidado(cliente: Cliente): boolean {
    return Boolean(cliente.reengajamento_enviado_em && cliente.ultima_visita
        && new Date(cliente.reengajamento_enviado_em) >= new Date(cliente.ultima_visita));
}

/** Iniciais em tom neutro: a cor fica para o que tem significado (status, profissional). */
function Iniciais({ nome }: { nome: string }) {
    const iniciais = nome.trim().split(/\s+/).slice(0, 2).map(word => word[0]?.toUpperCase() ?? '').join('');
    return (
        <div className="font-titulo flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-[13px]" style={{ background: 'var(--bg-surface-2)', color: 'var(--text-2)' }} aria-hidden>
            {iniciais}
        </div>
    );
}


function maskTelefone(value: string) {
    const digits = value.replace(/\D/g, '').slice(0, 11);
    if (digits.length <= 2) return digits;
    if (digits.length <= 6) return `(${digits.slice(0, 2)}) ${digits.slice(2)}`;
    if (digits.length <= 10) return `(${digits.slice(0, 2)}) ${digits.slice(2, 6)}-${digits.slice(6)}`;
    return `(${digits.slice(0, 2)}) ${digits.slice(2, 7)}-${digits.slice(7)}`;
}

export default function ClientesIndex({ clientes, filtros, resumo, reengajamento }: Props) {
    const naAbaSumidos = filtros.segmento === 'sumidos';
    const [convidando, setConvidando] = useState<number | null>(null);
    const convidar = (cliente: Cliente) => {
        setConvidando(cliente.id);
        router.post(route('tenant.clientes.reengajar', cliente.id), {}, {
            preserveScroll: true,
            onFinish: () => setConvidando(null),
        });
    };
    const [busca, setBusca] = useState(filtros.busca ?? '');
    const [selecionados, setSelecionados] = useState<number[]>([]);
    // No celular as caixas de seleção só aparecem quando a pessoa pede.
    const [modoSelecao, setModoSelecao] = useState(false);
    const [excluindo, setExcluindo] = useState(false);
    const [erroExclusao, setErroExclusao] = useState<string | null>(null);
    const [cadastroAberto, setCadastroAberto] = useState(false);
    const timerRef = useRef<ReturnType<typeof setTimeout> | null>(null);
    const cadastro = useForm({ nome: '', telefone: '', observacoes: '' });

    const idsPagina = useMemo(() => clientes.data.map(cliente => cliente.id), [clientes.data]);
    const todosSelecionados = idsPagina.length > 0 && idsPagina.every(id => selecionados.includes(id));

    useEffect(() => () => {
        if (timerRef.current) clearTimeout(timerRef.current);
    }, []);

    const navegar = (params: { busca?: string; segmento?: string }) => {
        if (timerRef.current) {
            clearTimeout(timerRef.current);
            timerRef.current = null;
        }
        setSelecionados([]);
        router.get(route('tenant.clientes.index'), params, { preserveState: true, replace: true });
    };

    const pesquisar = (valor: string) => {
        setBusca(valor);
        if (timerRef.current) clearTimeout(timerRef.current);
        timerRef.current = setTimeout(() => navegar({
            ...(valor ? { busca: valor } : {}),
            ...(filtros.segmento ? { segmento: filtros.segmento } : {}),
        }), 350);
    };

    const filtrarSegmento = (segmento: string) => navegar({
        ...(busca ? { busca } : {}),
        ...(segmento ? { segmento } : {}),
    });

    const alternarCliente = (id: number) => {
        setSelecionados(current => current.includes(id) ? current.filter(item => item !== id) : [...current, id]);
    };

    const alternarPagina = () => {
        setSelecionados(current => todosSelecionados
            ? current.filter(id => !idsPagina.includes(id))
            : Array.from(new Set([...current, ...idsPagina])));
    };

    const excluirSelecionados = async () => {
        const quantidade = selecionados.length;
        if (!quantidade || !window.confirm(`Excluir os dados pessoais de ${quantidade} cliente${quantidade > 1 ? 's' : ''}? Os agendamentos serão preservados de forma anonimizada.`)) return;

        setExcluindo(true);
        setErroExclusao(null);
        try {
            await axios.delete(route('tenant.clientes.destroy-bulk'), {
                data: { cliente_ids: selecionados },
            });
            setSelecionados([]);
            router.reload({ only: ['clientes', 'resumo'] });
        } catch {
            setErroExclusao('Não foi possível anonimizar os clientes selecionados. Nenhum lote parcial foi processado.');
        } finally {
            setExcluindo(false);
        }
    };

    const abrirCadastro = () => {
        cadastro.reset();
        cadastro.clearErrors();
        setCadastroAberto(true);
    };

    const salvarCliente = (event: React.FormEvent) => {
        event.preventDefault();
        cadastro.post(route('tenant.clientes.store'), {
            onSuccess: () => {
                cadastro.reset();
                setCadastroAberto(false);
            },
        });
    };

    const segmentos = [
        { value: '', label: 'Todos', count: resumo.total },
        { value: 'recorrentes', label: 'Recorrentes', count: resumo.recorrentes },
        { value: 'sem_agendamento', label: 'Sem agendamento', count: resumo.sem_agendamento },
        { value: 'sumidos', label: 'Sumidos', count: resumo.sumidos },
    ];

    const sairDaSelecao = () => {
        setSelecionados([]);
        setModoSelecao(false);
    };

    return (
        <AppLayout>
            <Head title="Clientes" />

            <div className="mx-auto max-w-3xl lg:mx-0">
                <header className="flex items-start justify-between gap-4">
                    <div className="min-w-0">
                        <h1 className="font-titulo text-[28px] leading-tight text-primary sm:text-[32px]">Clientes</h1>
                        <p className="mt-1 text-[15px]" style={{ color: 'var(--text-2)' }}>
                            {resumo.total === 0
                                ? 'Ninguém cadastrado ainda.'
                                : `${resumo.total} ${resumo.total === 1 ? 'cliente' : 'clientes'}, ${resumo.recorrentes} já ${resumo.recorrentes === 1 ? 'marcou' : 'marcaram'} mais de uma vez.`}
                        </p>
                    </div>
                    <button type="button" onClick={abrirCadastro} className="btn-primary min-h-11 shrink-0 px-4">
                        Novo cliente
                    </button>
                </header>

                {/* Grupos como abas do caderno: sublinhado marca a aba aberta. */}
                <nav className="scroll-hidden mt-5 flex gap-5 overflow-x-auto" style={{ borderBottom: '1px solid var(--border)' }} aria-label="Grupos de clientes">
                    {segmentos.map(item => {
                        const ativo = (filtros.segmento ?? '') === item.value;
                        return (
                            <button
                                key={item.value}
                                type="button"
                                onClick={() => filtrarSegmento(item.value)}
                                aria-current={ativo ? 'page' : undefined}
                                className="-mb-px flex min-h-11 shrink-0 items-center gap-1.5 text-[14px] transition-colors"
                                style={{
                                    color: ativo ? 'var(--text-1)' : 'var(--text-3)',
                                    fontWeight: ativo ? 600 : 500,
                                    borderBottom: `2px solid ${ativo ? 'var(--accent)' : 'transparent'}`,
                                }}
                            >
                                {item.label}
                                <span className="tabular-nums" style={{ color: 'var(--text-3)', fontWeight: 400 }}>{item.count}</span>
                            </button>
                        );
                    })}
                </nav>

                {naAbaSumidos && (
                    <div className="mt-4 py-1 pl-4 text-[13px]" style={{ borderLeft: '3px solid var(--accent)', color: 'var(--text-2)' }}>
                        <p>Vieram, mas não voltam há mais de {reengajamento.dias} dias e não têm nada marcado.</p>
                        <p className="mt-1" style={{ color: 'var(--text-3)' }}>
                            {reengajamento.ativo
                                ? 'O convite automático para voltar está ligado: sai uma vez por ausência, de manhã.'
                                : <>O convite automático está desligado. <a href={route('tenant.configuracoes.assistente')} className="font-medium underline underline-offset-4" style={{ color: 'var(--accent)' }}>Ligar em Atendimento automático</a>.</>}
                        </p>
                    </div>
                )}

                <div className="relative mt-4">
                    <svg className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2" width={15} height={15} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" style={{ color: 'var(--text-3)' }}>
                        <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                    </svg>
                    <input type="search" value={busca} onChange={event => pesquisar(event.target.value)} aria-label="Buscar clientes por nome ou telefone" placeholder="Buscar por nome ou telefone" className="input pl-9" />
                </div>

                {clientes.data.length > 0 && (
                    <div className="mt-4 flex min-h-11 items-center justify-between gap-3">
                        {modoSelecao ? (
                            <label className="flex min-h-11 cursor-pointer items-center gap-3">
                                <input type="checkbox" checked={todosSelecionados} onChange={alternarPagina} className="h-4 w-4 rounded-sm" />
                                <span className="text-[13px]" style={{ color: 'var(--text-2)' }}>
                                    {selecionados.length > 0 ? `${selecionados.length} ${selecionados.length === 1 ? 'selecionado' : 'selecionados'}` : 'Marcar esta página'}
                                </span>
                            </label>
                        ) : (
                            <span className="text-[13px]" style={{ color: 'var(--text-3)' }}>
                                {clientes.total} {clientes.total === 1 ? 'resultado' : 'resultados'}
                            </span>
                        )}
                        <button type="button" onClick={modoSelecao ? sairDaSelecao : () => setModoSelecao(true)} className="text-[13px] font-medium underline-offset-4 hover:underline" style={{ color: 'var(--accent)' }}>
                            {modoSelecao ? 'Cancelar seleção' : 'Selecionar'}
                        </button>
                    </div>
                )}

                {modoSelecao && selecionados.length > 0 && (
                    <div className="mb-3 py-1 pl-4" style={{ borderLeft: '3px solid var(--danger-text)' }}>
                        <p className="text-[13px]" style={{ color: 'var(--text-2)' }}>A anonimização apaga nome e telefone e mantém o histórico de atendimentos sem identificar a pessoa.</p>
                        <button type="button" onClick={excluirSelecionados} disabled={excluindo} className="mt-2 min-h-10 rounded-lg px-4 text-sm font-semibold text-white disabled:opacity-50" style={{ background: '#c2352a' }}>
                            {excluindo ? 'Anonimizando…' : `Anonimizar ${selecionados.length} ${selecionados.length === 1 ? 'cliente' : 'clientes'}`}
                        </button>
                    </div>
                )}

                {erroExclusao && (
                    <p className="mb-3 py-1 pl-4 text-sm" style={{ borderLeft: '3px solid var(--danger-text)', color: 'var(--danger-text)' }}>
                        {erroExclusao}
                    </p>
                )}

                {clientes.data.length === 0 ? (
                    <div className="mt-4 py-6" style={{ borderTop: '1px solid var(--border)', borderBottom: '1px solid var(--border)' }}>
                        <p className="text-[15px] font-medium text-primary">
                            {busca || filtros.segmento ? 'Nenhum cliente neste filtro.' : 'Nenhum cliente cadastrado.'}
                        </p>
                        <p className="mt-1 text-[13px]" style={{ color: 'var(--text-3)' }}>
                            {busca || filtros.segmento ? 'Limpe a busca ou escolha outro grupo.' : 'Quem conversar pelo WhatsApp entra aqui sozinho. Você também pode cadastrar à mão.'}
                        </p>
                        {busca || filtros.segmento ? (
                            <button type="button" onClick={() => { setBusca(''); filtrarSegmento(''); }} className="mt-3 text-sm font-medium underline underline-offset-4" style={{ color: 'var(--accent)' }}>Limpar filtros</button>
                        ) : (
                            <button type="button" onClick={abrirCadastro} className="btn-primary mt-3 min-h-11">Cadastrar cliente</button>
                        )}
                    </div>
                ) : (
                    <ul style={{ borderBottom: '1px solid var(--border)' }}>
                        {clientes.data.map(cliente => {
                            const selecionado = selecionados.includes(cliente.id);
                            const total = cliente.agendamentos_count;
                            return (
                                <li key={cliente.id} className="flex items-center gap-1" style={{ borderTop: '1px solid var(--border)', background: selecionado ? 'var(--accent-light)' : undefined }}>
                                    {modoSelecao && (
                                        // Área de toque de 44px em volta da caixinha, que sozinha tem 16px.
                                        <label className="-ml-3 flex h-11 w-11 shrink-0 cursor-pointer items-center justify-center">
                                            <input type="checkbox" checked={selecionado} onChange={() => alternarCliente(cliente.id)} aria-label={`Selecionar ${cliente.nome}`} className="h-4 w-4 rounded-sm" />
                                        </label>
                                    )}
                                    <button
                                        type="button"
                                        onClick={() => modoSelecao ? alternarCliente(cliente.id) : router.visit(route('tenant.clientes.show', cliente.id))}
                                        className="flex min-h-16 min-w-0 flex-1 items-center gap-3.5 py-3 text-left transition-opacity hover:opacity-85"
                                    >
                                        <Iniciais nome={cliente.nome} />
                                        <div className="min-w-0 flex-1">
                                            <p className="truncate text-[15px] font-medium text-primary">{cliente.nome}</p>
                                            <p className="mt-0.5 text-[13px] tabular-nums" style={{ color: 'var(--text-3)' }}>{formatarTelefone(cliente.telefone)}</p>
                                            {cliente.mensagens_automaticas_desativadas_em && (
                                                <p className="mt-0.5 truncate text-xs" style={{ color: 'var(--amber-text)' }}>
                                                    Não recebe mensagens automáticas desde {new Date(cliente.mensagens_automaticas_desativadas_em).toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' })}
                                                </p>
                                            )}
                                        </div>
                                        {naAbaSumidos && cliente.ultima_visita ? (
                                            <span className="shrink-0 text-right text-[13px] tabular-nums" style={{ color: 'var(--text-2)' }}>
                                                Última vez {dataCurta(cliente.ultima_visita)}
                                                {jaConvidado(cliente) && (
                                                    <span className="block text-xs" style={{ color: 'var(--text-3)' }}>Convidado {dataCurta(cliente.reengajamento_enviado_em!)}</span>
                                                )}
                                            </span>
                                        ) : (
                                            <span className="shrink-0 text-[13px] tabular-nums" style={{ color: total > 0 ? 'var(--text-2)' : 'var(--accent)' }}>
                                                {total > 0 ? `${total} ${total === 1 ? 'agendamento' : 'agendamentos'}` : 'Novo'}
                                            </span>
                                        )}
                                    </button>
                                    {naAbaSumidos && !modoSelecao && reengajamento.pode_convidar && !jaConvidado(cliente) && !cliente.mensagens_automaticas_desativadas_em && (
                                        <button
                                            type="button"
                                            onClick={() => convidar(cliente)}
                                            disabled={convidando === cliente.id}
                                            className="btn-secondary min-h-10 shrink-0 px-3 text-xs"
                                        >
                                            {convidando === cliente.id ? 'Enviando…' : 'Chamar de volta'}
                                        </button>
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                )}

                {clientes.last_page > 1 && (
                    <div className="flex gap-1 overflow-x-auto py-3">
                        {clientes.links.map((link, index) => (
                            <button
                                key={index}
                                disabled={!link.url}
                                onClick={() => link.url && router.get(link.url, {}, { preserveState: true })}
                                className="min-h-10 min-w-10 shrink-0 rounded-lg px-3 py-1.5 text-[13px] font-medium tabular-nums transition-colors disabled:opacity-40"
                                style={link.active ? { background: 'var(--accent)', color: 'var(--accent-contrast)' } : { color: 'var(--text-2)' }}
                                dangerouslySetInnerHTML={{ __html: link.label }}
                            />
                        ))}
                    </div>
                )}
            </div>

            <Modal show={cadastroAberto} maxWidth="md" onClose={() => setCadastroAberto(false)}>
                    <form onSubmit={salvarCliente} className="p-5">
                        <div className="mb-5 flex items-start justify-between gap-3">
                            <div>
                                <h2 className="text-lg font-semibold text-primary">Novo cliente</h2>
                                <p className="mt-1 text-xs" style={{ color: 'var(--text-3)' }}>Cadastre somente o necessário para agendar ou iniciar uma conversa.</p>
                            </div>
                            <button type="button" onClick={() => setCadastroAberto(false)} className="flex h-10 w-10 items-center justify-center rounded-full hover:bg-(--bg-surface-2)" style={{ color: 'var(--text-3)' }} aria-label="Fechar cadastro">
                                <svg width={14} height={14} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5"><path d="M18 6L6 18M6 6l12 12" /></svg>
                            </button>
                        </div>
                        <div className="space-y-4">
                            <FormField label="Nome" htmlFor="novo-cliente-nome" error={cadastro.errors.nome} required>
                                <input id="novo-cliente-nome" autoFocus value={cadastro.data.nome} onChange={event => cadastro.setData('nome', event.target.value)} className="input" maxLength={120} />
                            </FormField>
                            <FormField label="Telefone com DDD" htmlFor="novo-cliente-telefone" error={cadastro.errors.telefone} required>
                                <input id="novo-cliente-telefone" value={cadastro.data.telefone} onChange={event => cadastro.setData('telefone', maskTelefone(event.target.value))} className="input" inputMode="tel" autoComplete="tel" placeholder="(54) 99999-1234" />
                            </FormField>
                            <FormField label="Observação" htmlFor="novo-cliente-observacoes" hint="Opcional. Use para preferências ou informações úteis no atendimento.">
                                <textarea id="novo-cliente-observacoes" value={cadastro.data.observacoes} onChange={event => cadastro.setData('observacoes', event.target.value)} className="input min-h-20 resize-none" maxLength={2000} />
                            </FormField>
                        </div>
                        <div className="mt-5 flex gap-2">
                            <button type="button" onClick={() => setCadastroAberto(false)} className="btn-secondary min-h-11 flex-1 justify-center">Cancelar</button>
                            <button type="submit" disabled={cadastro.processing || !cadastro.data.nome || !cadastro.data.telefone} className="btn-primary min-h-11 flex-1 justify-center">
                                {cadastro.processing ? 'Salvando…' : 'Salvar cliente'}
                            </button>
                        </div>
                    </form>
            </Modal>
        </AppLayout>
    );
}
