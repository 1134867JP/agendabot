import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import type { EstadoPush } from '@/lib/push';

const push = vi.hoisted(() => ({
    estado: 'desligado' as EstadoPush,
    ligarPush: vi.fn(async () => 'ligado' as EstadoPush),
    testarPush: vi.fn(async (): Promise<string | null> => null),
}));

vi.mock('@inertiajs/react', () => ({ usePage: () => ({ props: { pushPublicKey: 'BChave' } }) }));
vi.mock('@/lib/push', () => ({
    estadoPush: async () => push.estado,
    ligarPush: push.ligarPush,
    desligarPush: vi.fn(async () => 'desligado'),
    testarPush: push.testarPush,
}));

import NotificacoesCelular from '@/Components/NotificacoesCelular';

describe('NotificacoesCelular', () => {
    beforeEach(() => {
        localStorage.clear();
        push.estado = 'desligado';
        push.ligarPush.mockClear();
        push.testarPush.mockClear();
    });

    it('cartão ativa e manda um teste na hora', async () => {
        render(<NotificacoesCelular variante="cartao" />);

        fireEvent.click(await screen.findByRole('button', { name: 'Ativar notificações' }));

        await screen.findByText('Pronto. Mandamos um aviso de teste para este aparelho.');
        expect(push.ligarPush).toHaveBeenCalledWith('BChave');
        expect(push.testarPush).toHaveBeenCalledOnce();
    });

    it('"Agora não" esconde o cartão e ele não volta na próxima visita', async () => {
        const { container, unmount } = render(<NotificacoesCelular variante="cartao" />);
        fireEvent.click(await screen.findByRole('button', { name: 'Agora não' }));
        expect(container.innerHTML).toBe('');
        unmount();

        const segunda = render(<NotificacoesCelular variante="cartao" />);
        await waitFor(() => expect(segunda.container.innerHTML).toBe(''));
    });

    it('cartão some quando já está ligado; o Perfil oferece teste e desligar', async () => {
        push.estado = 'ligado';
        const cartao = render(<NotificacoesCelular variante="cartao" />);
        await waitFor(() => expect(cartao.container.innerHTML).toBe(''));
        cartao.unmount();

        render(<NotificacoesCelular variante="secao" />);
        expect(await screen.findByRole('button', { name: 'Enviar teste' })).toBeTruthy();
        expect(screen.getByRole('button', { name: 'Desativar neste aparelho' })).toBeTruthy();
    });

    it('no iPhone fora da tela de início, explica como instalar', async () => {
        push.estado = 'iphone-instalar';
        render(<NotificacoesCelular variante="cartao" />);

        expect(await screen.findByText(/Adicionar à Tela de Início/)).toBeTruthy();
        expect(screen.queryByRole('button', { name: 'Ativar notificações' })).toBeNull();
    });
});
