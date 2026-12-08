import { Head, router } from '@inertiajs/react';
import axios from 'axios';
import { FormEvent, ReactNode, useEffect, useMemo, useRef, useState } from 'react';
import PublicoLayout from '@/Layouts/PublicoLayout';
import SeletorHorario from '@/Components/Publico/SeletorHorario';
import {
    DiaDisponivel,
    EstabelecimentoPublico,
    ProfissionalPublico,
    ServicoPublico,
    formatarDuracao,
    formatarFaixa,
    formatarValor,
    mascararTelefone,
    mensagemDeErro,
} from '@/types/publico';

interface Props {
    estabelecimento: EstabelecimentoPublico;
    servicos: ServicoPublico[];
    profissionais: ProfissionalPublico[];
    politicaCancelamento: string | null;
}

type Passo = 'servico' | 'profissional' | 'horario' | 'dados';
const QUALQUER = 0;

export default function Agendar({ estabelecimento, servicos, profissionais, politicaCancelamento }: Props) {
    const [passo, setPasso] = useState<Passo>('servico');
    const [servicoId, setServicoId] = useState<number | null>(null);
    const [profissionalId, setProfissionalId] = useState<number | null>(null);
    const [dias, setDias] = useState<DiaDisponivel[] | null>(null);
    const [carregando, setCarregando] = useState(false);
    const [data, setData] = useState<string | null>(null);
    const [hora, setHora] = useState<string | null>(null);
    const [nome, setNome] = useState('');
    const [telefone, setTelefone] = useState('');
    const [site, setSite] = useState('');
    const [enviando, setEnviando] = useState(false);
    const [erro, setErro] = useState<string | null>(null);

    const servico = servicos.find(s => s.id === servicoId) ?? null;
    const quemFaz = useMemo(
        () => profissionais.filter(p => p.servicos.some(s => s.servico_id === servicoId)),
        [profissionais, servicoId],
    );
    const profissional = profissionais.find(p => p.id === profissionalId) ?? null;
    const doProfissional = profissional?.servicos.find(s => s.servico_id === servicoId) ?? null;
    const rotulo = estabelecimento.rotulo_profissional.toLowerCase();

    const carregarDias = async () => {
        if (!servicoId || profissionalId === null) return;
        setCarregando(true);
        setErro(null);
        try {
            const { data: resposta } = await axios.get(route('publico.disponibilidade', estabelecimento.slug), {
                params: { servico_id: servicoId, profissional_id: profissionalId || undefined },
            });
            setDias(resposta.dias);
        } catch (e) {
            setDias([]);
            setErro(mensagemDeErro(e, 'Não conseguimos carregar os horários. Tente de novo.'));
        } finally {
            setCarregando(false);
        }
    };

    // Ao trocar de passo, volta ao topo do passo: no celular a escolha anterior
    // costuma estar no fim da lista e o passo novo abria pela metade.
    const topoRef = useRef<HTMLDivElement>(null);
    const primeiroPasso = useRef(true);
    useEffect(() => {
        if (primeiroPasso.current) { primeiroPasso.current = false; return; }
        const topo = topoRef.current;
        if (!topo || topo.getBoundingClientRect().top >= 0) return;
        const reduzir = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
        topo.scrollIntoView({ block: 'start', behavior: reduzir ? 'auto' : 'smooth' });
    }, [passo]);

    useEffect(() => {
        if (passo === 'horario') carregarDias();
    }, [passo, servicoId, profissionalId]); // eslint-disable-line react-hooks/exhaustive-deps

    const escolherServico = (id: number) => {
        setServicoId(id);
        setDias(null);
        setData(null);
        setHora(null);
        const fazem = profissionais.filter(p => p.servicos.some(s => s.servico_id === id));
        if (fazem.length === 1) {
            setProfissionalId(fazem[0].id);
            setPasso('horario');
        } else {
            setProfissionalId(null);
            setPasso('profissional');
        }
    };

    const escolherProfissional = (id: number) => {
        setProfissionalId(id);
        setDias(null);
        setData(null);
        setHora(null);
        setPasso('horario');
    };

    const voltar = () => {
        setErro(null);
        if (passo === 'dados') setPasso('horario');
        else if (passo === 'horario') setPasso(quemFaz.length > 1 ? 'profissional' : 'servico');
        else setPasso('servico');
    };

    const confirmar = async (e: FormEvent) => {
        e.preventDefault();
        if (!servicoId || !data || !hora) return;
        setEnviando(true);
        setErro(null);
        try {
            const { data: resposta } = await axios.post(route('publico.agendar', estabelecimento.slug), {
                servico_id: servicoId,
                profissional_id: profissionalId || null,
                data,
                hora,
                nome,
                telefone,
                site,
            });
            router.visit(resposta.redirect);
        } catch (err) {
            const status = (err as { response?: { status?: number } }).response?.status;
            setErro(mensagemDeErro(err));
            setEnviando(false);
            if (status === 409) {
                // O horário foi ocupado: volta para a grade já atualizada.
                setHora(null);
                setPasso('horario');
                carregarDias();
            }
        }
    };

    const numeroPasso = { servico: 1, profissional: 2, horario: 3, dados: 4 }[passo];
    const valorEscolhido = doProfissional ? formatarValor(doProfissional.valor) : servico ? formatarFaixa(servico.valor_min, servico.valor_max) : null;
    const duracaoEscolhida = doProfissional?.duracao_minutos ?? servico?.duracao_minutos ?? null;
    const diaEscolhido = dias?.find(d => d.data === data) ?? null;

    return (
        <PublicoLayout estabelecimento={estabelecimento}>
            <Head title="Agendar horário" />

            <div ref={topoRef} className="mb-4 flex min-h-11 scroll-mt-3 items-center justify-between gap-3">
                {passo !== 'servico' ? (
                    <button type="button" onClick={voltar} className="-ml-2 inline-flex min-h-11 items-center gap-1 rounded-lg px-2 text-sm font-medium" style={{ color: 'var(--accent)' }}>
                        <span aria-hidden>←</span> Voltar
                    </button>
                ) : <span />}
                <span className="text-xs font-medium" style={{ color: 'var(--text-3)' }}>Passo {numeroPasso} de 4</span>
            </div>
            <div className="mb-6 flex gap-1.5" aria-hidden>
                {[1, 2, 3, 4].map(n => (
                    <span key={n} className="h-1 flex-1 rounded-full" style={{ background: n <= numeroPasso ? 'var(--accent)' : 'var(--border-strong)' }} />
                ))}
            </div>

            {erro && (
                <div role="alert" className="mb-4 rounded-xl px-4 py-3 text-sm" style={{ background: 'var(--danger-btn-bg)', border: '1px solid var(--danger-btn-bdr)', color: 'var(--danger-text)' }}>
                    {erro}
                </div>
            )}

            {passo === 'servico' && (
                <Secao titulo="Qual serviço você quer?">
                    {servicos.map(s => (
                        <Opcao key={s.id} onClick={() => escolherServico(s.id)} titulo={s.nome} descricao={s.descricao}
                            detalhe={[formatarDuracao(s.duracao_minutos), formatarFaixa(s.valor_min, s.valor_max)].filter(Boolean).join(' · ')} />
                    ))}
                </Secao>
            )}

            {passo === 'profissional' && servico && (
                <Secao titulo={`Com qual ${rotulo}?`} subtitulo={servico.nome}>
                    <Opcao onClick={() => escolherProfissional(QUALQUER)} titulo="Qualquer um" descricao="Mostramos todos os horários livres e escolhemos quem estiver disponível." destaque />
                    {quemFaz.map(p => {
                        const item = p.servicos.find(s => s.servico_id === servicoId);
                        return (
                            <Opcao key={p.id} onClick={() => escolherProfissional(p.id)} titulo={p.nome}
                                detalhe={item ? [formatarDuracao(item.duracao_minutos), formatarValor(item.valor)].filter(Boolean).join(' · ') : null} />
                        );
                    })}
                </Secao>
            )}

            {passo === 'horario' && servico && (
                <Secao titulo="Escolha o dia e o horário" subtitulo={`${servico.nome} · ${profissional?.nome ?? `qualquer ${rotulo}`}`}>
                    <SeletorHorario
                        dias={dias}
                        carregando={carregando}
                        data={data}
                        hora={hora}
                        onData={d => { setData(d); setHora(null); }}
                        onHora={setHora}
                    />
                    {/* Fica preso no rodapé: no celular a lista de horários é longa e o botão sumia lá embaixo. */}
                    <div
                        className="sticky bottom-0 z-10 -mx-4 mt-2 px-4 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))]"
                        style={{ background: 'linear-gradient(to top, var(--bg-app) 70%, transparent)' }}
                    >
                        <button type="button" className="btn-primary h-14 w-full text-base" disabled={!data || !hora} onClick={() => { setErro(null); setPasso('dados'); }}>
                            {hora ? `Continuar com ${hora}` : 'Escolha um horário'}
                        </button>
                    </div>
                </Secao>
            )}

            {passo === 'dados' && servico && data && hora && (
                <Secao titulo="Seus dados">
                    <div className="rounded-xl border p-4 text-sm" style={{ background: 'var(--bg-surface)', borderColor: 'var(--border)' }}>
                        <Linha rotulo="Serviço" valor={servico.nome} />
                        <Linha rotulo={estabelecimento.rotulo_profissional} valor={profissional?.nome ?? 'Primeiro disponível'} />
                        <Linha rotulo="Quando" valor={`${diaEscolhido ? `${diaEscolhido.rotulo ?? diaEscolhido.semana}, ${diaEscolhido.dia}/${data.slice(5, 7)}` : data} às ${hora}`} />
                        {duracaoEscolhida && <Linha rotulo="Duração" valor={formatarDuracao(duracaoEscolhida)} />}
                        {valorEscolhido && <Linha rotulo="Valor" valor={valorEscolhido} />}
                    </div>

                    <form onSubmit={confirmar} className="mt-4 space-y-4" noValidate>
                        <div>
                            <label htmlFor="publico-nome" className="label mb-1">Seu nome</label>
                            <input id="publico-nome" className="input h-12 text-base" value={nome} onChange={e => setNome(e.target.value)}
                                autoComplete="name" maxLength={80} required />
                        </div>
                        <div>
                            <label htmlFor="publico-telefone" className="label mb-1">Seu WhatsApp</label>
                            <input id="publico-telefone" className="input h-12 text-base" value={telefone}
                                onChange={e => setTelefone(mascararTelefone(e.target.value))}
                                inputMode="tel" autoComplete="tel-national" placeholder="(00) 00000-0000" required />
                            <p className="mt-1 text-xs" style={{ color: 'var(--text-3)' }}>Enviamos a confirmação e o link para cancelar ou remarcar.</p>
                        </div>
                        {/* Armadilha para robôs: invisível para pessoas. */}
                        <div aria-hidden="true" style={{ position: 'absolute', left: '-10000px', width: 1, height: 1, overflow: 'hidden' }}>
                            <label htmlFor="publico-site">Site</label>
                            <input id="publico-site" tabIndex={-1} autoComplete="off" value={site} onChange={e => setSite(e.target.value)} />
                        </div>
                        {politicaCancelamento && (
                            <p className="text-xs" style={{ color: 'var(--text-3)' }}>{politicaCancelamento}</p>
                        )}
                        <button type="submit" className="btn-primary h-14 w-full text-base" disabled={enviando || nome.trim().length < 2 || telefone.replace(/\D/g, '').length < 10}>
                            {enviando ? 'Confirmando…' : 'Confirmar agendamento'}
                        </button>
                    </form>
                </Secao>
            )}
        </PublicoLayout>
    );
}

function Secao({ titulo, subtitulo, children }: { titulo: string; subtitulo?: string; children: ReactNode }) {
    return (
        <section>
            <h2 className="text-xl font-semibold" style={{ letterSpacing: '-0.01em' }}>{titulo}</h2>
            {subtitulo && <p className="mt-0.5 text-sm" style={{ color: 'var(--text-2)' }}>{subtitulo}</p>}
            <div className="mt-4 space-y-3">{children}</div>
        </section>
    );
}

function Opcao({ titulo, descricao, detalhe, destaque, onClick }: {
    titulo: string; descricao?: string | null; detalhe?: string | null; destaque?: boolean; onClick: () => void;
}) {
    return (
        <button
            type="button"
            onClick={onClick}
            className={`flex min-h-16 w-full items-center gap-3 rounded-xl border px-4 py-3 text-left transition hover:border-(--accent) hover:shadow-sm active:scale-[0.99] ${destaque ? 'border-(--accent)' : 'border-(--border-strong)'}`}
            style={{ background: 'var(--bg-surface)' }}
        >
            <span className="min-w-0 flex-1">
                <span className="block text-base font-semibold">{titulo}</span>
                {descricao && <span className="mt-0.5 block text-sm" style={{ color: 'var(--text-2)' }}>{descricao}</span>}
                {detalhe && <span className="mt-0.5 block text-sm font-medium" style={{ color: 'var(--accent)' }}>{detalhe}</span>}
            </span>
            <span aria-hidden className="text-xl" style={{ color: 'var(--text-3)' }}>›</span>
        </button>
    );
}

function Linha({ rotulo, valor }: { rotulo: string; valor: string }) {
    return (
        <div className="flex justify-between gap-4 py-1">
            <span style={{ color: 'var(--text-3)' }}>{rotulo}</span>
            <span className="text-right font-medium">{valor}</span>
        </div>
    );
}
