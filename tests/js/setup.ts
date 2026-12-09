import { afterEach } from 'vitest';
import { cleanup } from '@testing-library/react';

// Ziggy: nos testes, route('nome', params) vira um caminho previsível.
(globalThis as unknown as { route: unknown }).route = (nome: string, params?: unknown) =>
    `/${nome}${params === undefined ? '' : `/${[params].flat().join('/')}`}`;

afterEach(() => cleanup());
