import { beforeAll, describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';
import { DetalheBloqueioModal, NovoBloqueioModal } from '@/Components/Agenda/BloqueioModais';
import type { AgendamentoCalendario, EntidadeAgenda } from '@/Components/Agenda/tipos';

// O Modal (headlessui) consulta matchMedia, que o jsdom não implementa.
beforeAll(() => {
    window.matchMedia ??= ((query: string) => ({
        matches: false,
        media: query,
        onchange: null,
        addEventListener: () => {},
        removeEventListener: () => {},
        addListener: () => {},
        removeListener: () => {},
        dispatchEvent: () => false,
    })) as typeof window.matchMedia;
});

const bloqueio: AgendamentoCalendario = {
    id: 42,
    tipo: 'bloqueio',
    title: 'Almoço',
    start: '2026-12-10T15:00:00Z',
    end: '2026-12-10T16:00:00Z',
    telefone: '',
    status: 'bloqueado',
    valor_total: null,
    origem: 'manual',
    profissional_id: 7,
    profissional_nome: 'João',
    servico_nome: null,
};

const entidades: EntidadeAgenda[] = [
    { id: 7, nome: 'João', tipo: 'profissional', cor: '#000' },
    { id: 8, nome: 'Pedro', tipo: 'profissional', cor: '#111' },
];

describe('DetalheBloqueioModal', () => {
    it('mostra o bloqueio e remove pelo id', () => {
        const onRemover = vi.fn();
        const onFechar = vi.fn();
        render(<DetalheBloqueioModal bloqueio={bloqueio} onFechar={onFechar} onRemover={onRemover} />);

        expect(screen.getByText('Almoço')).toBeTruthy();
        expect(screen.getByText('João')).toBeTruthy();

        fireEvent.click(screen.getByText('Remover bloqueio'));
        expect(onRemover).toHaveBeenCalledWith(42);

        fireEvent.click(screen.getByText('Fechar'));
        expect(onFechar).toHaveBeenCalled();
    });
});

describe('NovoBloqueioModal', () => {
    const props = () => ({
        modal: { data: '2026-12-10', hora: '09:00' },
        form: { fim: '10:00', motivo: '' },
        entidades,
        entidadeId: 7,
        tipoEntidade: 'profissional' as const,
        erro: null,
        salvando: false,
        onMudarHora: vi.fn(),
        onMudarForm: vi.fn(),
        onMudarEntidade: vi.fn(),
        onFechar: vi.fn(),
        onCriar: vi.fn(),
    });

    it('repassa as alterações dos campos para quem controla o estado', () => {
        const p = props();
        render(<NovoBloqueioModal {...p} />);

        fireEvent.change(screen.getByLabelText('Início'), { target: { value: '12:00' } });
        fireEvent.change(screen.getByLabelText('Término'), { target: { value: '13:00' } });
        fireEvent.change(screen.getByLabelText('Motivo'), { target: { value: 'Folga' } });
        fireEvent.change(screen.getByLabelText('Profissional'), { target: { value: '8' } });

        expect(p.onMudarHora).toHaveBeenCalledWith('12:00');
        expect(p.onMudarForm).toHaveBeenCalledWith({ fim: '13:00' });
        expect(p.onMudarForm).toHaveBeenCalledWith({ motivo: 'Folga' });
        expect(p.onMudarEntidade).toHaveBeenCalledWith(8);
    });

    it('bloqueia com o botão e mostra o erro; desabilita enquanto salva', () => {
        const p = props();
        const { rerender } = render(<NovoBloqueioModal {...p} erro="Já existe um agendamento" />);

        expect(screen.getByText('Já existe um agendamento')).toBeTruthy();
        fireEvent.click(screen.getByText('Bloquear'));
        expect(p.onCriar).toHaveBeenCalledTimes(1);

        rerender(<NovoBloqueioModal {...p} salvando />);
        expect((screen.getByText('Salvando…') as HTMLButtonElement).disabled).toBe(true);
    });
});
