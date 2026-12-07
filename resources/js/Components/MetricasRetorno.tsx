import { Link } from '@inertiajs/react';
import { ReactNode } from 'react';

/** Espelha o retorno de App\Services\MetricasRetornoService::calcular(). */
export interface MetricasRetorno {
    mes: { inicio: string; rotulo: string; rotulo_anterior: string };
    faltas: { taxa: number | null; quantidade: number; base: number; taxa_anterior: number | null };
    confirmacao: { taxa: number | null; quantidade: number; base: number; taxa_anterior: number | null };
    cancelamentos: {
        horas_regra: number;
        total: number;
        com_antecedencia: number;
        em_cima_da_hora: number;
        sem_registro: number;
        taxa_em_cima_da_hora: number | null;
        taxa_em_cima_da_hora_anterior: number | null;
    };
    reaproveitados: { quantidade: number | null; cancelados: number; quantidade_anterior: number | null };
    receita_recuperada: { valor: number | null; valor_anterior: number | null };
}

const SEM_DADOS = 'Sem dados ainda';

function percentual(valor: number | null): string {
    return valor === null ? '—' : `${valor.toLocaleString('pt-BR', { maximumFractionDigits: 1 })}%`;
}

function reais(valor: number | null): string {
    return valor === null ? '—' : valor.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL', maximumFractionDigits: 0 });
}

function plural(n: number, singular: string, pluralTexto: string): string {
    return `${n} ${n === 1 ? singular : pluralTexto}`;
}

function capitalizar(texto: string): string {
    return texto.charAt(0).toUpperCase() + texto.slice(1);
}

/* ─── Bloco compacto da tela "Hoje" ─────────────────────────────────────── */

export function RetornoDoMesResumo({ metricas, hrefDesempenho }: { metricas: MetricasRetorno; hrefDesempenho: string | null }) {
    const { faltas, confirmacao, reaproveitados, receita_recuperada } = metricas;
    const itens = [
        { rotulo: 'Faltas', valor: percentual(faltas.taxa), titulo: faltas.taxa === null ? SEM_DADOS : `${faltas.quantidade} de ${faltas.base} não vieram` },
        { rotulo: 'Confirmaram', valor: percentual(confirmacao.taxa), titulo: confirmacao.taxa === null ? SEM_DADOS : `${confirmacao.quantidade} de ${confirmacao.base} lembretes` },
        { rotulo: 'Reaproveitados', valor: reaproveitados.quantidade === null ? '—' : String(reaproveitados.quantidade), titulo: reaproveitados.quantidade === null ? 'Nenhum cancelamento no mês' : `de ${plural(reaproveitados.cancelados, 'cancelado', 'cancelados')}` },
        { rotulo: 'Recuperado', valor: reais(receita_recuperada.valor), titulo: receita_recuperada.valor === null ? 'Nenhum cancelamento no mês' : 'com horários reaproveitados' },
    ];

    return (
        <section
            aria-label={`Retorno de ${metricas.mes.rotulo}`}
            className="flex flex-col gap-3 rounded-xl px-4 py-3 sm:flex-row sm:items-center sm:gap-5"
            style={{ background: 'var(--bg-surface)', border: '1px solid var(--border)' }}
        >
            <p className="text-[10px] font-semibold uppercase tracking-widest sm:shrink-0 sm:whitespace-nowrap" style={{ color: 'var(--text-3)' }}>
                {capitalizar(metricas.mes.rotulo.split(' ')[0])} até agora
            </p>
            <dl className="grid flex-1 grid-cols-2 gap-x-4 gap-y-2 sm:grid-cols-4">
                {itens.map(item => (
                    <div key={item.rotulo} className="min-w-0" title={item.titulo}>
                        <dt className="truncate text-[11px]" style={{ color: 'var(--text-3)' }}>{item.rotulo}</dt>
                        <dd className="truncate text-sm font-semibold text-primary sm:text-base">{item.valor}</dd>
                    </div>
                ))}
            </dl>
            {hrefDesempenho && (
                <Link href={hrefDesempenho} className="shrink-0 text-xs font-semibold" style={{ color: 'var(--accent)' }}>
                    Ver desempenho →
                </Link>
            )}
        </section>
    );
}

/* ─── Seção completa da tela "Desempenho" ───────────────────────────────── */

/**
 * Variação contra o mês anterior. `melhor` diz para que lado é bom
 * (faltas: menor; confirmações: maior).
 */
function Comparacao({
    atual,
    anterior,
    mesAnterior,
    melhor,
    formatar,
    unidadeDiferenca,
}: {
    atual: number | null;
    anterior: number | null;
    mesAnterior: string;
    melhor: 'maior' | 'menor';
    formatar: (valor: number) => string;
    unidadeDiferenca?: string;
}) {
    if (anterior === null) {
        return <p className="text-xs" style={{ color: 'var(--text-3)' }}>Em {mesAnterior}: sem dados</p>;
    }
    if (atual === null) {
        return <p className="text-xs" style={{ color: 'var(--text-3)' }}>Em {mesAnterior}: {formatar(anterior)}</p>;
    }

    const diferenca = Math.round((atual - anterior) * 10) / 10;
    const bom = diferenca === 0 ? null : (diferenca < 0) === (melhor === 'menor');
    const seta = diferenca > 0 ? '↑' : diferenca < 0 ? '↓' : '';

    return (
        <p className="text-xs" style={{ color: 'var(--text-3)' }}>
            Em {mesAnterior}: {formatar(anterior)}
            {unidadeDiferenca && diferenca !== 0 && (
                <span className="ml-1.5 font-semibold" style={{ color: bom ? 'var(--jade)' : 'var(--danger-text)' }}>
                    {seta} {Math.abs(diferenca).toLocaleString('pt-BR', { maximumFractionDigits: 1 })}{unidadeDiferenca}
                </span>
            )}
        </p>
    );
}

function CartaoMetrica({
    titulo,
    valor,
    detalhe,
    explicacao,
    rodape,
    children,
}: {
    titulo: string;
    valor: string;
    detalhe: string;
    explicacao: string;
    rodape?: ReactNode;
    children?: ReactNode;
}) {
    const semDados = valor === '—';

    return (
        <div className="card flex flex-col gap-3 p-4 sm:p-5">
            <div>
                <p className="text-xs font-medium uppercase tracking-widest" style={{ color: 'var(--text-3)' }}>{titulo}</p>
                <p className={`mt-2 font-bold text-primary ${semDados ? 'text-lg' : 'text-3xl'}`}>{semDados ? SEM_DADOS : valor}</p>
                <p className="mt-1 text-xs" style={{ color: 'var(--text-2)' }}>{detalhe}</p>
            </div>
            {children}
            <p className="text-xs leading-relaxed" style={{ color: 'var(--text-3)' }}>{explicacao}</p>
            {rodape && <div className="mt-auto pt-1">{rodape}</div>}
        </div>
    );
}

function BarraCancelamentos({ cancelamentos }: { cancelamentos: MetricasRetorno['cancelamentos'] }) {
    const { total, com_antecedencia, em_cima_da_hora, sem_registro, horas_regra } = cancelamentos;
    if (total === 0) return null;

    const partes = [
        { rotulo: `Com mais de ${horas_regra}h de antecedência`, valor: com_antecedencia, cor: 'var(--jade)' },
        { rotulo: 'Em cima da hora', valor: em_cima_da_hora, cor: 'var(--danger-text)' },
        { rotulo: 'Sem registro de quando', valor: sem_registro, cor: 'var(--border-strong)' },
    ].filter(parte => parte.valor > 0);

    return (
        <div>
            <div className="anim-grow-x flex h-2 overflow-hidden rounded-full" style={{ background: 'var(--border)' }} aria-hidden>
                {partes.map(parte => (
                    <div key={parte.rotulo} style={{ width: `${(parte.valor / total) * 100}%`, background: parte.cor }} />
                ))}
            </div>
            <ul className="mt-2 space-y-1">
                {partes.map(parte => (
                    <li key={parte.rotulo} className="flex items-center justify-between gap-3 text-xs" style={{ color: 'var(--text-2)' }}>
                        <span className="flex items-center gap-2">
                            <span className="h-2 w-2 shrink-0 rounded-full" style={{ background: parte.cor }} />
                            {parte.rotulo}
                        </span>
                        <span className="font-semibold">{parte.valor}</span>
                    </li>
                ))}
            </ul>
        </div>
    );
}

export function RetornoDoMesDetalhado({ metricas }: { metricas: MetricasRetorno }) {
    const { faltas, confirmacao, cancelamentos, reaproveitados, receita_recuperada, mes } = metricas;
    const mesAnterior = mes.rotulo_anterior;
    const pontos = ' p.p.';

    return (
        <section className="space-y-4" aria-labelledby="retorno-do-mes">
            <div>
                <h2 id="retorno-do-mes" className="text-base font-semibold text-primary">Retorno de {mes.rotulo}</h2>
                <p className="mt-1 text-xs" style={{ color: 'var(--text-3)' }}>
                    Quanto da agenda virou atendimento de verdade neste mês. Os números são do mês corrente até agora, comparados com o mês anterior inteiro.
                </p>
            </div>

            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <CartaoMetrica
                    titulo="Faltas"
                    valor={percentual(faltas.taxa)}
                    detalhe={faltas.base === 0 ? 'Nenhum horário passou ainda neste mês' : `${plural(faltas.quantidade, 'cliente não veio', 'clientes não vieram')} de ${faltas.base}`}
                    explicacao="De cada 100 clientes com horário marcado que já passou, quantos não apareceram. Cancelados não entram na conta. Quanto menor, melhor."
                    rodape={<Comparacao atual={faltas.taxa} anterior={faltas.taxa_anterior} mesAnterior={mesAnterior} melhor="menor" formatar={v => percentual(v)} unidadeDiferenca={pontos} />}
                />
                <CartaoMetrica
                    titulo="Confirmaram pelo WhatsApp"
                    valor={percentual(confirmacao.taxa)}
                    detalhe={confirmacao.base === 0 ? 'Aparece quando os lembretes começarem a sair' : `${confirmacao.quantidade} de ${plural(confirmacao.base, 'cliente que recebeu lembrete', 'clientes que receberam lembrete')}`}
                    explicacao="Dos clientes que receberam lembrete ou pedido de confirmação, quantos responderam confirmando. Quem confirma quase sempre vem."
                    rodape={<Comparacao atual={confirmacao.taxa} anterior={confirmacao.taxa_anterior} mesAnterior={mesAnterior} melhor="maior" formatar={v => percentual(v)} unidadeDiferenca={pontos} />}
                />
                <CartaoMetrica
                    titulo="Cancelamentos"
                    valor={String(cancelamentos.total)}
                    detalhe={cancelamentos.total === 0
                        ? 'Ninguém desmarcou neste mês'
                        : cancelamentos.taxa_em_cima_da_hora === null
                            ? 'Ainda sem registro de quando foram cancelados'
                            : `${percentual(cancelamentos.taxa_em_cima_da_hora)} em cima da hora`}
                    explicacao={`Cancelar com mais de ${cancelamentos.horas_regra}h de antecedência dá tempo de encaixar outro cliente. Em cima da hora quase sempre vira cadeira vazia.`}
                    rodape={<Comparacao atual={cancelamentos.taxa_em_cima_da_hora} anterior={cancelamentos.taxa_em_cima_da_hora_anterior} mesAnterior={mesAnterior} melhor="menor" formatar={v => `${percentual(v)} em cima da hora`} />}
                >
                    <BarraCancelamentos cancelamentos={cancelamentos} />
                </CartaoMetrica>
                <CartaoMetrica
                    titulo="Horários reaproveitados"
                    valor={reaproveitados.quantidade === null ? '—' : String(reaproveitados.quantidade)}
                    detalhe={reaproveitados.quantidade === null
                        ? 'Nenhum horário foi cancelado neste mês'
                        : `de ${plural(reaproveitados.cancelados, 'horário cancelado', 'horários cancelados')}`}
                    explicacao="Quando um cliente desmarca e outro pega o mesmo horário com o mesmo profissional, a cadeira não fica vazia."
                    rodape={<Comparacao atual={reaproveitados.quantidade} anterior={reaproveitados.quantidade_anterior} mesAnterior={mesAnterior} melhor="maior" formatar={v => String(v)} />}
                />
                <CartaoMetrica
                    titulo="Receita recuperada"
                    valor={reais(receita_recuperada.valor)}
                    detalhe={receita_recuperada.valor === null ? 'Nenhum horário foi cancelado neste mês' : 'dos clientes que ocuparam horários desmarcados'}
                    explicacao="Dinheiro que teria sido perdido com os cancelamentos e voltou porque o horário foi ocupado de novo. Faltas não entram."
                    rodape={<Comparacao atual={receita_recuperada.valor} anterior={receita_recuperada.valor_anterior} mesAnterior={mesAnterior} melhor="maior" formatar={v => reais(v)} />}
                />
            </div>
        </section>
    );
}
