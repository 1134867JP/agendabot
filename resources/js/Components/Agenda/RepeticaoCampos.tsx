/**
 * Campos de "horário fixo" no formulário de novo agendamento: repetir toda
 * semana ou a cada 2 semanas, por um número de vezes ou sem data para acabar.
 */
export type Repeticao = '' | 'semanal' | 'quinzenal';

interface Props {
    repetir: Repeticao;
    repeticoes: string;
    onChange: (repetir: Repeticao, repeticoes: string) => void;
    idPrefixo?: string;
}

export default function RepeticaoCampos({ repetir, repeticoes, onChange, idPrefixo = 'novo-agendamento' }: Props) {
    return (
        <div className="grid grid-cols-2 gap-3">
            <div className={repetir ? '' : 'col-span-2'}>
                <label className="label mb-1" htmlFor={`${idPrefixo}-repetir`}>Repetir</label>
                <select
                    id={`${idPrefixo}-repetir`}
                    value={repetir}
                    onChange={e => onChange(e.target.value as Repeticao, repeticoes)}
                    className="input"
                >
                    <option value="">Não repetir</option>
                    <option value="semanal">Toda semana (horário fixo)</option>
                    <option value="quinzenal">A cada 2 semanas</option>
                </select>
            </div>
            {repetir && (
                <div>
                    <label className="label mb-1" htmlFor={`${idPrefixo}-repeticoes`}>Quantas vezes</label>
                    <select
                        id={`${idPrefixo}-repeticoes`}
                        value={repeticoes}
                        onChange={e => onChange(repetir, e.target.value)}
                        className="input"
                    >
                        <option value="">Sem data para acabar</option>
                        {[4, 8, 12, 26, 52].map(n => (
                            <option key={n} value={String(n)}>{n} vezes</option>
                        ))}
                    </select>
                </div>
            )}
            {repetir && (
                <p className="col-span-2 text-xs" style={{ color: 'var(--text-3)' }}>
                    Datas com conflito ou fora do expediente são puladas e avisadas depois de salvar.
                </p>
            )}
        </div>
    );
}
