import { router } from '@inertiajs/react';
import { useState } from 'react';
import { AgendamentoCalendario, EntidadeAgenda } from './tipos';
import { addMinutesToTime } from './utils';

/**
 * Bloqueios de horário da agenda (almoço, folga, reunião): abrir o formulário,
 * salvar, ver o detalhe de um bloqueio e removê-lo.
 */
export function useBloqueio({ entidades, entidadeId, aoMudar }: {
    entidades: EntidadeAgenda[];
    /** Profissional ou recurso escolhido na agenda; vira o padrão do formulário. */
    entidadeId: number;
    /** Recarrega a agenda depois de criar ou remover. */
    aoMudar: () => void;
}) {
    const [novo, setNovo] = useState<{ data: string; hora: string } | null>(null);
    const [form, setForm] = useState({ fim: '10:00', motivo: '' });
    const [entidadeEscolhida, setEntidadeEscolhida] = useState<number>(() => entidades[0]?.id ?? 0);
    const [erro, setErro] = useState<string | null>(null);
    const [salvando, setSalvando] = useState(false);
    const [detalhe, setDetalhe] = useState<AgendamentoCalendario | null>(null);

    const abrir = (data: string, hora: string) => {
        setEntidadeEscolhida(entidadeId || entidades[0]?.id || 0);
        setForm({ fim: addMinutesToTime(hora, 60), motivo: '' });
        setErro(null);
        setNovo({ data, hora });
    };

    const mudarInicio = (hora: string) => setNovo(atual => (atual ? { ...atual, hora } : atual));

    const salvar = () => {
        if (!novo || !entidadeEscolhida) return;
        if (form.fim <= novo.hora) {
            setErro('O término deve ser posterior ao início.');
            return;
        }

        setSalvando(true);
        setErro(null);
        const entidade = entidades.find(item => item.id === entidadeEscolhida);
        const payload = {
            inicio: `${novo.data}T${novo.hora}:00`,
            fim: `${novo.data}T${form.fim}:00`,
            motivo: form.motivo,
            ...(entidade?.tipo === 'recurso'
                ? { recurso_id: entidadeEscolhida }
                : { profissional_id: entidadeEscolhida }),
        };

        router.post(route('tenant.agenda.bloqueios.store'), payload, {
            onSuccess: () => {
                setNovo(null);
                aoMudar();
            },
            onError: errors => setErro((Object.values(errors)[0] as string) ?? 'Erro ao bloquear horário.'),
            onFinish: () => setSalvando(false),
        });
    };

    const remover = (id: number) => {
        if (!window.confirm('Remover este bloqueio e liberar o horário?')) return;
        router.delete(route('tenant.agenda.bloqueios.destroy', id), {
            onSuccess: () => {
                setDetalhe(null);
                aoMudar();
            },
        });
    };

    return {
        novo,
        abrir,
        fechar: () => setNovo(null),
        mudarInicio,
        form,
        setForm,
        entidadeEscolhida,
        setEntidadeEscolhida,
        erro,
        salvando,
        salvar,
        detalhe,
        verDetalhe: setDetalhe,
        fecharDetalhe: () => setDetalhe(null),
        remover,
    };
}

export type Bloqueio = ReturnType<typeof useBloqueio>;
