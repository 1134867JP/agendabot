// Nome mostrado depois do título da página na aba do navegador. Dentro do
// painel é o nome do estabelecimento; fora dele (site, login) é o nome do app.
const nomeApp = import.meta.env.VITE_APP_NAME || 'Agendabot';
let nomeAtual: string | null = null;

export function definirNomeDaAba(nome: string | null | undefined): void {
    nomeAtual = nome?.trim() || null;
}

export function tituloDaAba(titulo: string): string {
    const marca = nomeAtual ?? nomeApp;
    return titulo ? `${titulo} - ${marca}` : marca;
}
