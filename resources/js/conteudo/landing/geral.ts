/**
 * Textos que aparecem em todas as páginas do site público: nome, menu,
 * rodapé e as frases curtas de garantia ("Sem cartão para começar").
 *
 * Links apontam para o NOME da rota do Laravel (routes/web.php), não para a
 * URL, para não quebrarem se o endereço mudar. `ancora` leva até uma seção
 * da página (o `id` da <Secao>).
 */

export const MARCA = 'Agendabot';

export type LinkSite = {
    rotulo: string;
    rota: string;
    ancora?: string;
    params?: Record<string, string>;
};

/** Menu do topo. No celular vira a lista do botão ☰. */
export const MENU: LinkSite[] = [
    { rotulo: 'Como funciona', rota: 'home', ancora: 'como-funciona' },
    { rotulo: 'Para quem', rota: 'home', ancora: 'para-quem' },
    { rotulo: 'Preços', rota: 'precos' },
];

export const LINK_ENTRAR: LinkSite = { rotulo: 'Entrar', rota: 'login' };

/** Botão verde de cadastro (menu, barra fixa do celular). */
export const CHAMADA_CADASTRO = {
    curta: 'Começar grátis',
    rota: 'onboarding.step1',
};

export const RODAPE: LinkSite[] = [
    { rotulo: 'Preços', rota: 'precos' },
    { rotulo: 'Entrar', rota: 'login' },
    { rotulo: 'Criar conta', rota: 'onboarding.step1' },
    { rotulo: 'Termos', rota: 'termos' },
    { rotulo: 'Privacidade', rota: 'privacidade' },
];

/** Frases curtas com ✓ embaixo dos botões de cadastro. */
export const GARANTIAS = ['Sem cartão para começar', 'Pronto em 5 minutos', 'Cancele quando quiser'];

/** Monta o endereço de um LinkSite. */
export function hrefDe(link: LinkSite): string {
    const base = route(link.rota, link.params);
    return link.ancora ? `${base}#${link.ancora}` : base;
}

/** Troca `{dias}` pelos dias de teste grátis. */
export function comDias(texto: string, dias: number): string {
    return texto.replaceAll('{dias}', String(dias));
}
