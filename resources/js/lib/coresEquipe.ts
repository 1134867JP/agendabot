/**
 * Cor de cada profissional/espaço, a mesma em todas as telas (calendário, lista,
 * detalhe). Sai do id, não da posição na lista, para não mudar quando alguém
 * entra ou sai da equipe. Usa as variáveis de tom do tema (claro e escuro).
 */
export interface CorEquipe {
    accent: string;
    bg: string;
    text: string;
}

export const CORES_EQUIPE: CorEquipe[] = [
    { accent: 'var(--tone-green)', bg: 'rgba(52,211,153,0.10)', text: 'var(--tone-green-fg)' },
    { accent: 'var(--tone-blue)', bg: 'rgba(59,130,246,0.10)', text: 'var(--tone-blue-fg)' },
    { accent: 'var(--tone-amber)', bg: 'rgba(245,158,11,0.10)', text: 'var(--tone-amber-fg)' },
    { accent: 'var(--tone-violet)', bg: 'rgba(139,92,246,0.10)', text: 'var(--tone-violet-fg)' },
    { accent: 'var(--tone-pink)', bg: 'rgba(236,72,153,0.10)', text: 'var(--tone-pink-fg)' },
    { accent: 'var(--tone-cyan)', bg: 'rgba(6,182,212,0.10)', text: 'var(--tone-cyan-fg)' },
];

export function corDaEquipe(id: number | null | undefined): CorEquipe {
    if (!id) return CORES_EQUIPE[0];
    const n = CORES_EQUIPE.length;
    return CORES_EQUIPE[(((Math.abs(id) - 1) % n) + n) % n];
}
