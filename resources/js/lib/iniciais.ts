// Conectivos não viram inicial: "Barbearia do João" → "BJ", não "BD".
const CONECTIVOS = new Set(['de', 'da', 'do', 'das', 'dos', 'e', 'di', 'du', 'del', 'van', 'von']);

/**
 * Até duas iniciais de um nome, ignorando o que não é letra:
 * "João (demonstração)" → "JD", "  maria " → "M", "" → "?".
 */
export function iniciais(nome: string | null | undefined, max = 2): string {
    const palavras = (nome ?? '').match(/\p{L}[\p{L}\p{M}'’-]*/gu) ?? [];
    const fortes = palavras.filter(p => !CONECTIVOS.has(p.toLocaleLowerCase('pt-BR')));
    const letras = (fortes.length > 0 ? fortes : palavras)
        .slice(0, max)
        .map(p => p[0].toLocaleUpperCase('pt-BR'))
        .join('');
    return letras || '?';
}
