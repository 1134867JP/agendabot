/** Peças pequenas repetidas no topo da agenda (celular e computador). */

/** Botão quadrado de 40px com a seta ‹ ou ›. */
export function BotaoSeta({ direcao, rotulo, onClick }: { direcao: 'anterior' | 'proximo'; rotulo: string; onClick: () => void }) {
    return (
        <button
            type="button"
            onClick={onClick}
            aria-label={rotulo}
            className="flex h-10 w-10 items-center justify-center rounded-lg text-(--text-3) transition-colors hover:bg-(--bg-surface-2)"
        >
            <svg width={13} height={13} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round" aria-hidden>
                <path d={direcao === 'anterior' ? 'M15 18l-6-6 6-6' : 'M9 18l6-6-6-6'} />
            </svg>
        </button>
    );
}

/** Cadeado do "Bloquear horário". */
export function IconeCadeado({ tamanho }: { tamanho: number }) {
    return (
        <svg width={tamanho} height={tamanho} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden>
            <rect x="5" y="10" width="14" height="10" rx="2" /><path d="M8 10V7a4 4 0 0 1 8 0v3" />
        </svg>
    );
}

/** Rota da tela onde se cadastram quadras ou profissionais e seus horários. */
export const rotaCadastro = (usaRecursos: boolean) =>
    route(usaRecursos ? 'tenant.recursos.index' : 'tenant.profissionais.index');
