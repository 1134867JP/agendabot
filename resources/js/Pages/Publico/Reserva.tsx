import { Head, Link, router } from '@inertiajs/react';
import axios from 'axios';
import { useState } from 'react';
import PublicoLayout from '@/Layouts/PublicoLayout';
import SeletorHorario from '@/Components/Publico/SeletorHorario';
import { DiaDisponivel, EstabelecimentoPublico, ReservaPublica, formatarDuracao, formatarValor, mensagemDeErro } from '@/types/publico';

interface Props {
    estabelecimento: EstabelecimentoPublico;
    reserva: ReservaPublica;
    token: string;
    novo: boolean;
    politicaCancelamento: string | null;
}

type Modo = 'ver' | 'remarcar' | 'cancelar';

export default function Reserva({ estabelecimento, reserva, token, novo, politicaCancelamento }: Props) {
    const [modo, setModo] = useState<Modo>('ver');
    const [dias, setDias] = useState<DiaDisponivel[] | null>(null);
    const [carregando, setCarregando] = useState(false);
    const [data, setData] = useState<string | null>(null);
    const [hora, setHora] = useState<string | null>(null);
    const [enviando, setEnviando] = useState(false);
    const [erro, setErro] = useState<string | null>(null);
    const [aviso, setAviso] = useState<string | null>(novo ? 'Agendamento confirmado! Enviamos os detalhes no seu WhatsApp.' : null);

    const cancelado = reserva.status === 'cancelado';
    const params = { slug: estabelecimento.slug, token };
    const linkGoogleAgenda = 'https://calendar.google.com/calendar/render?' + new URLSearchParams({
        action: 'TEMPLATE',
        text: `${reserva.servico ?? 'Agendamento'} · ${estabelecimento.nome}`,
        dates: `${reserva.inicio_utc}/${reserva.fim_utc}`,
        details: `Para remarcar ou cancelar: ${window.location.origin}${window.location.pathname}`,
        location: [estabelecimento.endereco, estabelecimento.cidade].filter(Boolean).join(', '),
    }).toString();

    const carregarDias = async () => {
        setCarregando(true);
        try {
            const { data: resposta } = await axios.get(route('publico.reserva.disponibilidade', params));
            setDias(resposta.dias);
        } catch (e) {
            setDias([]);
            setErro(mensagemDeErro(e, 'Não conseguimos carregar os horários. Tente de novo.'));
        } finally {
            setCarregando(false);
        }
    };

    const abrirRemarcar = () => {
        setErro(null);
        setAviso(null);
        setData(null);
        setHora(null);
        setDias(null);
        setModo('remarcar');
        carregarDias();
    };

    const recarregar = (mensagem: string) => {
        router.reload({ only: ['reserva'], onSuccess: () => { setModo('ver'); setAviso(mensagem); setEnviando(false); } });
    };

    const remarcar = async () => {
        if (!data || !hora) return;
        setEnviando(true);
        setErro(null);
        try {
            await axios.post(route('publico.reserva.remarcar', params), { data, hora });
            recarregar('Pronto! Seu horário foi remarcado.');
        } catch (e) {
            setErro(mensagemDeErro(e));
            setEnviando(false);
            if ((e as { response?: { status?: number } }).response?.status === 409) {
                setHora(null);
                carregarDias();
            }
        }
    };

    const cancelar = async () => {
        setEnviando(true);
        setErro(null);
        try {
            await axios.post(route('publico.reserva.cancelar', params));
            recarregar('Seu agendamento foi cancelado.');
        } catch (e) {
            setErro(mensagemDeErro(e));
            setEnviando(false);
        }
    };

    return (
        <PublicoLayout estabelecimento={estabelecimento}>
            <Head title="Seu agendamento" />

            {aviso && (
                <div role="status" className="mb-4 flex items-start gap-3 rounded-xl px-4 py-3 text-sm font-medium"
                    style={{ background: 'var(--accent-light)', border: '1px solid var(--accent)', color: 'var(--accent)' }}>
                    <span aria-hidden className="text-base leading-5">✓</span>
                    <span>{aviso}</span>
                </div>
            )}
            {erro && (
                <div role="alert" className="mb-4 rounded-xl px-4 py-3 text-sm" style={{ background: 'var(--danger-btn-bg)', border: '1px solid var(--danger-btn-bdr)', color: 'var(--danger-text)' }}>
                    {erro}
                </div>
            )}

            <section className="rounded-2xl border p-5" style={{ background: 'var(--bg-surface)', borderColor: 'var(--border)' }}>
                <div className="flex items-start justify-between gap-3">
                    <h2 className="text-xl font-semibold">{cancelado ? 'Agendamento cancelado' : 'Seu agendamento'}</h2>
                    <span className={cancelado ? 'badge badge-red' : 'badge badge-green'}>{cancelado ? 'Cancelado' : 'Marcado'}</span>
                </div>
                <p className="mt-4 text-[26px] leading-tight font-semibold tabular-nums" style={{ textDecoration: cancelado ? 'line-through' : undefined }}>
                    {reserva.hora}
                </p>
                <p className="text-base" style={{ color: 'var(--text-2)' }}>{reserva.data_rotulo}</p>

                <dl className="mt-4 space-y-1.5 border-t pt-4 text-sm" style={{ borderColor: 'var(--border)' }}>
                    {reserva.servico && <Item rotulo="Serviço" valor={reserva.servico} />}
                    {reserva.profissional && <Item rotulo={estabelecimento.rotulo_profissional} valor={reserva.profissional} />}
                    <Item rotulo="Duração" valor={formatarDuracao(reserva.duracao_minutos)} />
                    {formatarValor(reserva.valor_total) && <Item rotulo="Valor" valor={formatarValor(reserva.valor_total)!} />}
                    <Item rotulo="Nome" valor={reserva.cliente_nome} />
                </dl>
            </section>

            {modo === 'ver' && !cancelado && (
                <div className="mt-4">
                    <p className="mb-2 text-sm" style={{ color: 'var(--text-2)' }}>Salvar na sua agenda</p>
                    <div className="grid grid-cols-2 gap-3">
                    <a className="btn-secondary h-12 w-full text-sm" href={linkGoogleAgenda} target="_blank" rel="noopener noreferrer">
                        Google Agenda
                    </a>
                    <a className="btn-secondary h-12 w-full text-sm" href={route('publico.reserva.calendario', params)}>
                        Agenda do celular
                    </a>
                    </div>
                </div>
            )}

            {modo === 'ver' && !cancelado && (reserva.pode_remarcar || reserva.pode_cancelar) && (
                <div className="mt-5 space-y-3">
                    {reserva.pode_remarcar && (
                        <button type="button" className="btn-primary h-14 w-full text-base" onClick={abrirRemarcar}>Remarcar horário</button>
                    )}
                    {reserva.pode_cancelar && (
                        <button type="button" className="btn-secondary h-14 w-full text-base" onClick={() => { setErro(null); setAviso(null); setModo('cancelar'); }}>
                            Cancelar agendamento
                        </button>
                    )}
                </div>
            )}

            {modo === 'ver' && !cancelado && !reserva.pode_remarcar && !reserva.pode_cancelar && (
                <p className="mt-5 text-sm" style={{ color: 'var(--text-2)' }}>
                    Para mudar este agendamento, fale com o estabelecimento pelo WhatsApp.
                </p>
            )}

            {modo === 'cancelar' && (
                <section className="mt-5 rounded-2xl border p-5" style={{ borderColor: 'var(--danger-btn-bdr)', background: 'var(--bg-surface)' }}>
                    <h3 className="text-lg font-semibold">Cancelar este horário?</h3>
                    <p className="mt-1 text-sm" style={{ color: 'var(--text-2)' }}>O horário fica livre para outra pessoa. Se quiser outro dia, use “Remarcar”.</p>
                    {politicaCancelamento && <p className="mt-2 text-xs" style={{ color: 'var(--text-3)' }}>{politicaCancelamento}</p>}
                    <div className="mt-4 space-y-3">
                        <button type="button" className="btn-danger h-14 w-full text-base" disabled={enviando} onClick={cancelar}>
                            {enviando ? 'Cancelando…' : 'Sim, cancelar'}
                        </button>
                        <button type="button" className="btn-secondary h-14 w-full text-base" disabled={enviando} onClick={() => setModo('ver')}>Manter agendamento</button>
                    </div>
                </section>
            )}

            {modo === 'remarcar' && (
                <section className="mt-6">
                    <h3 className="text-lg font-semibold">Escolha o novo dia e horário</h3>
                    <p className="mb-4 text-sm" style={{ color: 'var(--text-2)' }}>{[reserva.servico, reserva.profissional].filter(Boolean).join(' · ')}</p>
                    <SeletorHorario dias={dias} carregando={carregando} data={data} hora={hora}
                        onData={d => { setData(d); setHora(null); }} onHora={setHora} />
                    <div
                        className="sticky bottom-0 z-10 -mx-4 mt-4 flex gap-3 px-4 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))]"
                        style={{ background: 'linear-gradient(to top, var(--bg-app) 70%, transparent)' }}
                    >
                        <button type="button" className="btn-secondary h-14 shrink-0 px-5 text-base" disabled={enviando} onClick={() => { setModo('ver'); setErro(null); }}>Voltar</button>
                        <button type="button" className="btn-primary h-14 min-w-0 flex-1 text-base" disabled={!data || !hora || enviando} onClick={remarcar}>
                            {enviando ? 'Remarcando…' : hora ? `Remarcar para ${hora}` : 'Escolha um horário'}
                        </button>
                    </div>
                </section>
            )}

            {cancelado && (
                <Link href={route('publico.show', estabelecimento.slug)} className="btn-primary mt-5 h-14 w-full text-base">
                    Fazer novo agendamento
                </Link>
            )}
        </PublicoLayout>
    );
}

function Item({ rotulo, valor }: { rotulo: string; valor: string }) {
    return (
        <div className="flex justify-between gap-4">
            <dt style={{ color: 'var(--text-3)' }}>{rotulo}</dt>
            <dd className="text-right font-medium">{valor}</dd>
        </div>
    );
}
