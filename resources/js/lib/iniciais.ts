/**
 * Até duas iniciais de um nome, ignorando o que não é letra:
 * "João (demonstração)" → "JD", "  maria " → "M", "" → "?".
 */
export function iniciais(nome: string | null | undefined, max = 2): string {
    const palavras = (nome ?? '').match(/\p{L}[\p{L}\p{M}'’-]*/gu) ?? [];
    const letras = palavras.slice(0, max).map(p => p[0].toLocaleUpperCase('pt-BR')).join('');
    return letras || '?';
}
