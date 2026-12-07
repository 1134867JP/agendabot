/** Dígitos do número sem o código do país (55), quando presente. */
function digitosLocais(telefone: string): string {
    const digits = telefone.replace(/\D/g, '');
    return digits.startsWith('55') && digits.length >= 12 ? digits.slice(2) : digits;
}

/** Formata para exibição: (54) 99111-0002. Devolve o original se não reconhecer. */
export function formatarTelefone(telefone: string | null | undefined): string {
    if (!telefone) return '';
    const local = digitosLocais(telefone);
    if (local.length === 11) return `(${local.slice(0, 2)}) ${local.slice(2, 7)}-${local.slice(7)}`;
    if (local.length === 10) return `(${local.slice(0, 2)}) ${local.slice(2, 6)}-${local.slice(6)}`;
    return telefone;
}

/** Link para abrir a conversa no WhatsApp (wa.me exige o número com DDI). */
export function linkWhatsApp(telefone: string | null | undefined): string | null {
    if (!telefone) return null;
    const local = digitosLocais(telefone);
    if (local.length < 10) return null;
    return `https://wa.me/55${local}`;
}
