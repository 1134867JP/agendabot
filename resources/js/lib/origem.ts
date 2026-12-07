/** Como o agendamento chegou, em palavras do dono do estabelecimento. */
export function rotuloOrigem(origem: string | null | undefined): string {
    if (origem === 'bot' || origem === 'whatsapp') return 'WhatsApp';
    if (origem === 'pagina_publica') return 'Link de agendamento';
    return 'Manual';
}

export function badgeOrigem(origem: string | null | undefined): string {
    if (origem === 'bot' || origem === 'whatsapp') return 'badge-green';
    if (origem === 'pagina_publica') return 'badge-blue';
    return 'badge-gray';
}
