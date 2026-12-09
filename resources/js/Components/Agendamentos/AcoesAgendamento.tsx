import { useState, useEffect, useRef } from 'react';
import { createPortal } from 'react-dom';
import { Agendamento } from '@/types';

export function AcoesAgendamento({
    agendamento,
    onEditar,
    onConcluir,
    onMarcarFalta,
    onCancelar,
    onEncerrarSerie,
    onExcluir,
}: {
    agendamento: Agendamento;
    onEditar: () => void;
    onConcluir: () => void;
    onMarcarFalta: () => void;
    onCancelar: () => void;
    onEncerrarSerie: () => void;
    onExcluir: () => void;
}) {
    const [aberto, setAberto] = useState(false);
    const [posicao, setPosicao] = useState({ top: 0, left: 0 });
    const botaoRef = useRef<HTMLButtonElement>(null);
    const menuRef = useRef<HTMLDivElement>(null);
    const ativo = agendamento.status === "confirmado" || agendamento.status === "agendado";
    // Falta só faz sentido depois do horário; vale também para o que a rotina já concluiu.
    const podeMarcarFalta = !agendamento.no_show
        && (ativo || agendamento.status === "concluido")
        && new Date(agendamento.inicio).getTime() < Date.now();

    const alternarMenu = () => {
        if (!aberto && botaoRef.current) {
            const rect = botaoRef.current.getBoundingClientRect();
            const largura = 184;
            setPosicao({
                top: rect.bottom + 6,
                left: Math.max(12, Math.min(rect.right - largura, window.innerWidth - largura - 12)),
            });
        }
        setAberto((valor) => !valor);
    };

    useEffect(() => {
        if (!aberto) return;

        const fechar = (event: MouseEvent) => {
            const alvo = event.target as Node;
            if (!menuRef.current?.contains(alvo) && !botaoRef.current?.contains(alvo)) {
                setAberto(false);
            }
        };
        const fecharAoMover = () => setAberto(false);

        document.addEventListener("mousedown", fechar);
        window.addEventListener("resize", fecharAoMover);
        window.addEventListener("scroll", fecharAoMover, true);
        return () => {
            document.removeEventListener("mousedown", fechar);
            window.removeEventListener("resize", fecharAoMover);
            window.removeEventListener("scroll", fecharAoMover, true);
        };
    }, [aberto]);

    return (
        <div className="flex items-center justify-end gap-2 whitespace-nowrap" onClick={(event) => event.stopPropagation()}>
            <button
                ref={botaoRef}
                type="button"
                onClick={alternarMenu}
                aria-expanded={aberto}
                aria-haspopup="menu"
                aria-label={`Ações do agendamento de ${agendamento.cliente_nome}`}
                title="Ações"
                className="flex h-9 w-9 items-center justify-center rounded-lg transition-colors hover:bg-surface-2"
                style={{ color: "var(--text-2)", border: "1px solid var(--border-strong)" }}
            >
                <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                    <circle cx="5" cy="12" r="1.8" /><circle cx="12" cy="12" r="1.8" /><circle cx="19" cy="12" r="1.8" />
                </svg>
            </button>
            {aberto && createPortal(
                <div
                    ref={menuRef}
                    className="fixed z-100 w-[184px] rounded-xl p-1.5 shadow-2xl"
                    style={{
                        top: posicao.top,
                        left: posicao.left,
                        background: "var(--bg-surface)",
                        border: "1px solid var(--border-strong)",
                    }}
                    role="menu"
                >
                    <button type="button" onClick={() => { setAberto(false); onEditar(); }} className="w-full rounded-lg px-3 py-2 text-left text-xs font-medium transition-colors hover:bg-surface-2" style={{ color: "var(--text-2)" }} role="menuitem">
                        Editar
                    </button>
                    {podeMarcarFalta && (
                        <button type="button" onClick={() => { setAberto(false); onMarcarFalta(); }} className="w-full rounded-lg px-3 py-2 text-left text-xs font-medium transition-colors hover:bg-surface-2" style={{ color: "var(--text-2)" }} role="menuitem">
                            Marcar falta
                        </button>
                    )}
                    {ativo && (
                        <>
                            <button type="button" onClick={() => { setAberto(false); onConcluir(); }} className="w-full rounded-lg px-3 py-2 text-left text-xs font-medium transition-colors hover:bg-surface-2" style={{ color: "var(--text-2)" }} role="menuitem">
                                Marcar como concluído
                            </button>
                            <button type="button" onClick={() => { setAberto(false); onCancelar(); }} className="w-full rounded-lg px-3 py-2 text-left text-xs font-medium transition-colors hover:bg-red-500/10" style={{ color: "var(--danger-text)" }} role="menuitem">
                                {agendamento.serie_id ? "Cancelar só este" : "Cancelar agendamento"}
                            </button>
                            {agendamento.serie_id && (
                                <button type="button" onClick={() => { setAberto(false); onEncerrarSerie(); }} className="w-full rounded-lg px-3 py-2 text-left text-xs font-medium transition-colors hover:bg-red-500/10" style={{ color: "var(--danger-text)" }} role="menuitem">
                                    Encerrar horário fixo
                                </button>
                            )}
                        </>
                    )}
                    <div className="my-1" style={{ borderTop: "1px solid var(--border)" }} />
                    <button type="button" onClick={() => { setAberto(false); onExcluir(); }} className="w-full rounded-lg px-3 py-2 text-left text-xs font-medium transition-colors hover:bg-red-500/10" style={{ color: "var(--danger-text)" }} role="menuitem">
                        Excluir permanentemente
                    </button>
                </div>,
                document.body,
            )}
        </div>
    );
}
