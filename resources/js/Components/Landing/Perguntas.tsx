import Icone from './Icone';

export type Pergunta = { titulo: string; texto: string };

/**
 * Lista de perguntas que abrem ao tocar. Usa <details> do próprio navegador:
 * funciona sem JavaScript, com teclado e com leitor de tela.
 */
export default function Perguntas({ itens }: { itens: Pergunta[] }) {
    return (
        <div className="flex flex-col gap-2.5">
            {itens.map(p => (
                <details
                    key={p.titulo}
                    className="site-pergunta group rounded-xl border border-site-borda bg-site-superficie transition-colors open:border-site-borda-forte open:bg-site-superficie-2"
                >
                    <summary className="flex min-h-14 cursor-pointer items-center justify-between gap-4 px-5 py-3.5 text-[15px] font-semibold text-site-texto">
                        {p.titulo}
                        <Icone
                            nome="mais"
                            tamanho={18}
                            className="shrink-0 text-site-verde transition-transform duration-200 group-open:rotate-45"
                        />
                    </summary>
                    <p className="px-5 pb-5 text-sm leading-relaxed text-site-texto-2">{p.texto}</p>
                </details>
            ))}
        </div>
    );
}
