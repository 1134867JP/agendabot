import { describe, expect, it } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';
import PacotesDoCliente, { PacoteCliente } from '@/Components/PacotesDoCliente';

const pacote = (extra: Partial<PacoteCliente> = {}): PacoteCliente => ({
    id: 1, nome: '4 cortes', sessoes_total: 4, sessoes_usadas: 1, saldo: 3, valor_pago: 160,
    comprado_em: '2026-12-01', expira_em: '2027-01-30', vencido: false, ...extra,
});

describe('PacotesDoCliente', () => {
    it('não aparece quando não há pacote nem o que vender', () => {
        const { container } = render(<PacotesDoCliente clienteId={7} pacotes={[]} disponiveis={[]} />);
        expect(container.innerHTML).toBe('');
    });

    it('mostra o saldo e só deixa remover venda sem sessões usadas', () => {
        render(
            <PacotesDoCliente
                clienteId={7}
                pacotes={[pacote(), pacote({ id: 2, nome: '10 barbas', sessoes_total: 10, sessoes_usadas: 0, saldo: 10 })]}
                disponiveis={[{ id: 9, nome: '4 cortes', sessoes: 4, valor: 160 }]}
            />,
        );

        expect(screen.getByText('3 de 4 sessões')).toBeTruthy();
        expect(screen.getByText('10 de 10 sessões')).toBeTruthy();
        expect(screen.getAllByRole('button', { name: 'Remover' })).toHaveLength(1);
    });

    it('abre o formulário de venda já com o valor do pacote', () => {
        render(<PacotesDoCliente clienteId={7} pacotes={[]} disponiveis={[{ id: 9, nome: '4 cortes', sessoes: 4, valor: 160 }]} />);

        fireEvent.click(screen.getByRole('button', { name: 'Vender pacote' }));

        expect((screen.getByLabelText('Valor pago') as HTMLInputElement).value).toBe('160');
        expect(screen.getByRole('button', { name: 'Registrar' })).toBeTruthy();
    });

    it('marca pacote vencido', () => {
        render(<PacotesDoCliente clienteId={7} pacotes={[pacote({ vencido: true, expira_em: '2026-11-30' })]} disponiveis={[]} />);
        expect(screen.getByText(/venceu 30\/11\/26/)).toBeTruthy();
    });
});
