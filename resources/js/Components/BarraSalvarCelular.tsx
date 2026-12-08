/**
 * No celular, formulário comprido deixa o "Salvar" lá no fim da página. Quando
 * há alteração pendente, esta barra flutua acima da navegação de baixo, como
 * nos apps. Fica dentro do <form>, então o botão envia o formulário.
 */
export default function BarraSalvarCelular({ visivel, processando, desabilitado = false }: {
    visivel: boolean;
    processando: boolean;
    desabilitado?: boolean;
}) {
    if (!visivel) return null;

    return (
        <div
            data-esconde-com-teclado
            className="glass-pop anim-sheet-up fixed inset-x-4 bottom-[calc(5.75rem+max(0.75rem,env(safe-area-inset-bottom)))] z-40 flex items-center gap-3 rounded-2xl py-2 pl-4 pr-2 shadow-xl lg:hidden print:hidden"
            style={{ border: '1px solid var(--border-strong)' }}
            role="status"
        >
            <span className="min-w-0 flex-1 truncate text-sm" style={{ color: 'var(--text-2)' }}>Alterações não salvas</span>
            <button type="submit" disabled={processando || desabilitado} className="btn-primary min-h-10 shrink-0 px-4 text-sm">
                {processando ? 'Salvando…' : 'Salvar'}
            </button>
        </div>
    );
}
