import { describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
    Link: ({ children, ...props }: { children: React.ReactNode }) => <a {...props}>{children}</a>,
}));

import Navbar from '@/Components/Landing/Navbar';
import Perguntas from '@/Components/Landing/Perguntas';
import { comDias } from '@/conteudo/landing/geral';
import { PARA_QUEM } from '@/conteudo/landing/home';
import { SEGMENTOS } from '@/conteudo/landing/segmentos';

describe('conteúdo da landing', () => {
    it('todo ramo listado na página inicial tem página própria', () => {
        for (const s of PARA_QUEM.segmentos) {
            expect(SEGMENTOS[s.slug], `falta "${s.slug}" em conteudo/landing/segmentos.ts`).toBeDefined();
        }
    });

    it('troca {dias} pelos dias de teste', () => {
        expect(comDias('Testar {dias} dias grátis', 7)).toBe('Testar 7 dias grátis');
    });
});

describe('menu do celular', () => {
    it('☰ abre e fecha a lista, e Esc fecha', () => {
        render(<Navbar />);
        const botao = screen.getByRole('button', { name: 'Abrir menu' });

        expect(botao.getAttribute('aria-expanded')).toBe('false');
        expect(document.getElementById('menu-celular')).toBeNull();

        fireEvent.click(botao);
        expect(screen.getByRole('button', { name: 'Fechar menu' }).getAttribute('aria-expanded')).toBe('true');
        expect(document.getElementById('menu-celular')).not.toBeNull();

        fireEvent.keyDown(window, { key: 'Escape' });
        expect(screen.getByRole('button', { name: 'Abrir menu' }).getAttribute('aria-expanded')).toBe('false');
        expect(document.getElementById('menu-celular')).toBeNull();
    });

    it('tocar num link fecha a lista', () => {
        render(<Navbar />);
        fireEvent.click(screen.getByRole('button', { name: 'Abrir menu' }));
        const menu = document.getElementById('menu-celular')!;
        fireEvent.click(menu.querySelector('a')!);
        expect(document.getElementById('menu-celular')).toBeNull();
    });
});

describe('perguntas', () => {
    it('mostra título e resposta', () => {
        render(<Perguntas itens={[{ titulo: 'Preciso de cartão?', texto: 'Não.' }]} />);
        expect(screen.getByText('Preciso de cartão?').closest('details')).not.toBeNull();
        expect(screen.getByText('Não.')).toBeTruthy();
    });
});
