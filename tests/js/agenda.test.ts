import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { addMinutesToTime, eventLane, horariosLivres, isValidPhone, minutoFim, subtrair } from '@/Components/Agenda/utils';
import type { AgendamentoCalendario, EntidadeAgenda, Expediente } from '@/Components/Agenda/tipos';

function evento(id: number, inicio: string, fim: string, extra: Partial<AgendamentoCalendario> = {}): AgendamentoCalendario {
    return {
        id, tipo: 'agendamento', title: `Cliente ${id}`, start: `${inicio}-03:00`, end: `${fim}-03:00`,
        telefone: '', status: 'confirmado', valor_total: null, origem: 'manual',
        profissional_id: 1, profissional_nome: 'João', servico_nome: null, ...extra,
    };
}

describe('utilitários da agenda', () => {
    it('subtrai horários ocupados das faixas livres', () => {
        expect(subtrair([[540, 1080]], [[720, 780]])).toEqual([[540, 720], [780, 1080]]);
        expect(subtrair([[540, 600]], [[500, 700]])).toEqual([]);
        expect(subtrair([[540, 600]], [[600, 700]])).toEqual([[540, 600]]);
    });

    it('término à meia-noite vira 24:00', () => {
        expect(minutoFim(evento(1, '2026-12-10T23:00:00', '2026-12-11T00:00:00'))).toBe(1440);
        expect(minutoFim(evento(1, '2026-12-10T09:00:00', '2026-12-10T09:30:00'))).toBe(570);
    });

    it('coloca eventos simultâneos lado a lado', () => {
        const a = evento(1, '2026-12-10T09:00:00', '2026-12-10T10:00:00');
        const b = evento(2, '2026-12-10T09:30:00', '2026-12-10T10:30:00', { profissional_id: 2 });
        const c = evento(3, '2026-12-10T11:00:00', '2026-12-10T12:00:00');
        expect(eventLane(a, [a, b, c])).toEqual({ index: 0, count: 2 });
        expect(eventLane(b, [a, b, c])).toEqual({ index: 1, count: 2 });
        expect(eventLane(c, [a, b, c])).toEqual({ index: 0, count: 1 });
    });

    it('soma minutos a um horário e valida telefone', () => {
        expect(addMinutesToTime('09:45', 30)).toBe('10:15');
        expect(isValidPhone('(54) 99111-0002')).toBe(true);
        expect(isValidPhone('1234')).toBe(false);
    });
});

describe('horários livres do dia', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        vi.setSystemTime(new Date('2026-12-09T08:00:00-03:00')); // quarta, antes de abrir
    });
    afterEach(() => vi.useRealTimers());

    const joao: EntidadeAgenda = { id: 1, nome: 'João', tipo: 'profissional', cor: '#000' };
    const expediente: Expediente[] = [{
        tipo: 'profissional', id: 1, dia_semana: 4, inicio: '09:00', fim: '18:00', pausa_inicio: '12:00', pausa_fim: '13:00',
    }];

    it('desconta almoço e agendamentos e ignora sobras curtas', () => {
        const quinta = new Date('2026-12-10T12:00:00-03:00');
        const eventos = [
            evento(1, '2026-12-10T09:00:00', '2026-12-10T10:00:00'),
            evento(2, '2026-12-10T10:10:00', '2026-12-10T11:00:00'), // sobra de 10 min antes: some
            evento(3, '2026-12-10T14:00:00', '2026-12-10T15:00:00', { status: 'cancelado' }), // não ocupa
        ];

        const livres = horariosLivres(quinta, [joao], expediente, eventos, 30).map(l => [l.inicio / 60, l.fim / 60]);

        expect(livres).toEqual([[11, 12], [13, 18]]);
    });

    it('dia que já passou não tem horários livres', () => {
        expect(horariosLivres(new Date('2026-12-03T12:00:00-03:00'), [joao], expediente, [], 30)).toEqual([]);
    });
});
