import { GARANTIAS } from '@/conteudo/landing/geral';
import Icone from './Icone';

/**
 * Frases curtas com ✓ ("Sem cartão para começar"...). No celular ficam uma
 * embaixo da outra; em tela maior, lado a lado.
 */
export default function Garantias({ itens = GARANTIAS, centralizado = false }: { itens?: string[]; centralizado?: boolean }) {
    return (
        <ul
            className={`flex flex-col gap-2 text-[13px] text-site-texto-3 sm:flex-row sm:flex-wrap sm:gap-x-5 ${
                centralizado ? 'items-center sm:justify-center' : 'items-start'
            }`}
        >
            {itens.map(item => (
                <li key={item} className="flex items-center gap-1.5">
                    <Icone nome="check" tamanho={12} espessura={2.5} className="shrink-0 text-site-verde-claro" />
                    {item}
                </li>
            ))}
        </ul>
    );
}
