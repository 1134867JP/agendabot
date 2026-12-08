/**
 * Marca o <html> com a classe "teclado-aberto" enquanto um campo de texto está
 * em foco num aparelho de toque. Assim a barra de navegação e os botões
 * flutuantes (marcados com data-esconde-com-teclado) saem da frente, como
 * acontece num app.
 */
const SEM_TECLADO = new Set(['checkbox', 'radio', 'range', 'color', 'button', 'submit', 'reset', 'file', 'image', 'hidden']);

function abreTeclado(el: Element | null): boolean {
    if (!el) return false;
    if (el instanceof HTMLTextAreaElement) return !el.readOnly;
    if (el instanceof HTMLInputElement) return !el.readOnly && !SEM_TECLADO.has(el.type);
    return el instanceof HTMLElement && el.isContentEditable;
}

export function iniciarTecladoVirtual(): void {
    if (typeof window === 'undefined' || !window.matchMedia?.('(pointer: coarse)').matches) return;

    const raiz = document.documentElement;
    const atualizar = () => raiz.classList.toggle('teclado-aberto', abreTeclado(document.activeElement));

    document.addEventListener('focusin', atualizar);
    // O foco pode passar direto de um campo para outro: confere depois que ele assenta.
    document.addEventListener('focusout', () => setTimeout(atualizar, 50));
}
