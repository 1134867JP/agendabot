import { Link } from '@inertiajs/react';
import { BotaoSeta, IconeCadeado, rotaCadastro } from './Controles';

export type VisaoAgenda = 'dia' | 'semana';

interface Props {
    visao: VisaoAgenda;
    onVisao: (visao: VisaoAgenda) => void;
    onAnterior: () => void;
    onProximo: () => void;
    onHoje: () => void;
    /** Texto do período na tela, ex.: "Qui., 10 de dez." ou "6 dez – 12 dez 2026". */
    periodo: string;
    carregando: boolean;
    /** Sem ninguém cadastrado: esconde os botões de agendar e bloquear. */
    temEntidades: boolean;
    usaRecursos: boolean;
    onBloquear: () => void;
    onNovo: () => void;
}

/** Barra de cima da agenda no computador: navegação, Dia/Semana e ações. */
export function BarraFerramentas({ visao, onVisao, onAnterior, onProximo, onHoje, periodo, carregando, temEntidades, usaRecursos, onBloquear, onNovo }: Props) {
    return (
        <div className="flex shrink-0 items-center gap-3 border-b border-(--border) px-5 py-3">
            <BotaoSeta direcao="anterior" rotulo={visao === 'dia' ? 'Dia anterior' : 'Semana anterior'} onClick={onAnterior} />
            <button
                onClick={onHoje}
                className="rounded-lg border border-(--border-strong) px-3 py-1.5 text-xs font-medium text-(--text-2) transition-colors hover:bg-(--bg-surface-2)"
            >
                Hoje
            </button>
            <BotaoSeta direcao="proximo" rotulo={visao === 'dia' ? 'Próximo dia' : 'Próxima semana'} onClick={onProximo} />

            <span className="whitespace-nowrap text-sm font-medium text-(--text-2)">{periodo}</span>

            <div className="ml-2 flex rounded-lg border border-(--border-strong) p-0.5" role="group" aria-label="Visualização">
                {(['dia', 'semana'] as const).map(opcao => (
                    <button
                        key={opcao}
                        type="button"
                        onClick={() => onVisao(opcao)}
                        aria-pressed={visao === opcao}
                        className={`rounded-md px-3 py-1 text-xs font-medium transition-colors ${
                            visao === opcao ? 'bg-(--bg-surface-2) text-(--text-1)' : 'text-(--text-3)'
                        }`}
                    >
                        {opcao === 'dia' ? 'Dia' : 'Semana'}
                    </button>
                ))}
            </div>

            <div className="flex-1" />

            {carregando && (
                <svg className="h-4 w-4 animate-spin text-(--text-3)" fill="none" viewBox="0 0 24 24" aria-hidden>
                    <circle className="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" strokeWidth="4" />
                    <path className="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" />
                </svg>
            )}

            {temEntidades && (
                <>
                    <Link href={rotaCadastro(usaRecursos)} className="btn-secondary whitespace-nowrap text-sm">
                        Configurar horários
                    </Link>
                    <button onClick={onBloquear} className="btn-secondary whitespace-nowrap text-sm">
                        <IconeCadeado tamanho={12} />
                        Bloquear
                    </button>
                    <button onClick={onNovo} className="btn-primary whitespace-nowrap text-sm">
                        <svg width={12} height={12} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round" aria-hidden>
                            <path d="M12 5v14M5 12h14" />
                        </svg>
                        {usaRecursos ? 'Nova reserva' : 'Novo agendamento'}
                    </button>
                </>
            )}
        </div>
    );
}
