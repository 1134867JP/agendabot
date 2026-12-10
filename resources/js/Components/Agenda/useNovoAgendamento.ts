import { router } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { resumoServicos } from '@/Components/ServicosCombo';
import { Repeticao } from './RepeticaoCampos';
import { ClienteBusca, ServicoAgenda } from './tipos';
import { addMinutesToTime, isValidPhone, normalizePhone } from './utils';

export type AberturaNovo = { data: string; hora: string; profissionalId?: number };

const FORM_VAZIO = { nome: '', tel: '', fim: '', obs: '', servicoId: 0, extras: [] as number[], repetir: '' as Repeticao, repeticoes: '' };

interface Opcoes {
    servicos: ServicoAgenda[];
    profissionais: { id: number; nome: string }[];
    recursos: { id: number }[];
    tipoEntidade: 'profissional' | 'recurso';
    /** Profissional ou recurso escolhido na agenda (0 = todos). */
    entidadeId: number;
    /** Recarrega a agenda depois de salvar. */
    aoSalvar: () => void;
}

/**
 * Estado e regras do "Novo agendamento" da agenda. Fica na página (e não
 * dentro do modal) de propósito: se a pessoa fecha sem salvar e abre de novo,
 * o que já tinha digitado continua lá.
 */
export function useNovoAgendamento({ servicos, profissionais, recursos, tipoEntidade, entidadeId, aoSalvar }: Opcoes) {
    const [abertura, setAbertura] = useState<AberturaNovo | null>(null);
    const [form, setForm] = useState(FORM_VAZIO);
    const [clientesEncontrados, setClientesEncontrados] = useState<ClienteBusca[]>([]);
    const [buscandoCliente, setBuscandoCliente] = useState(false);
    const [clienteSelecionadoId, setClienteSelecionadoId] = useState<number | null>(null);
    const buscaTimer = useRef<number | null>(null);
    const [profissionalId, setProfissionalId] = useState<number>(() => profissionais[0]?.id ?? 0);
    const [recursoId, setRecursoId] = useState<number>(() => recursos[0]?.id ?? 0);
    const [salvando, setSalvando] = useState(false);
    const [erro, setErro] = useState<string | null>(null);
    const telefoneValido = isValidPhone(form.tel);

    // ── Busca de cliente pelo nome ou telefone ──────────────────────────────
    const pesquisarCliente = (valor: string) => {
        setClienteSelecionadoId(null);
        if (buscaTimer.current) window.clearTimeout(buscaTimer.current);

        const termo = valor.trim();
        if (termo.length < 2) {
            setClientesEncontrados([]);
            setBuscandoCliente(false);
            return;
        }

        setBuscandoCliente(true);
        buscaTimer.current = window.setTimeout(async () => {
            try {
                const response = await fetch(`${route('tenant.clientes.search')}?q=${encodeURIComponent(termo)}`, {
                    headers: { Accept: 'application/json' },
                });
                const payload = await response.json() as { clientes?: ClienteBusca[] };
                setClientesEncontrados(response.ok ? (payload.clientes ?? []) : []);
            } catch {
                setClientesEncontrados([]);
            } finally {
                setBuscandoCliente(false);
            }
        }, 300);
    };

    const selecionarCliente = (cliente: ClienteBusca) => {
        setClienteSelecionadoId(cliente.id);
        setForm(f => ({ ...f, nome: cliente.nome, tel: normalizePhone(cliente.telefone) }));
        setClientesEncontrados([]);
    };

    // ── Serviços e término ──────────────────────────────────────────────────
    const servicosDisponiveis = useMemo(() => servicos.filter(servico =>
        (tipoEntidade === 'recurso' || servico.profissional_ids.length === 0 || servico.profissional_ids.includes(profissionalId))
        && (tipoEntidade === 'profissional' || servico.recurso_ids.length === 0 || servico.recurso_ids.includes(recursoId))
    ), [profissionalId, recursoId, servicos, tipoEntidade]);

    // Término = soma dos serviços com a duração própria do profissional.
    const fimPara = (servicoIds: number[], idProfissional: number, padrao: string) => {
        const ids = servicoIds.filter(Boolean);
        if (!abertura || ids.length === 0) return padrao;
        return addMinutesToTime(abertura.hora, resumoServicos(ids, servicos, idProfissional).duracao);
    };

    const mudarServico = (servicoId: number) => {
        setForm(f => {
            const extras = f.extras.filter(id => id !== servicoId);
            return { ...f, servicoId, extras, fim: fimPara([servicoId, ...extras], profissionalId, f.fim) };
        });
    };

    const mudarExtras = (extras: number[]) => {
        setForm(f => ({ ...f, extras, fim: fimPara([f.servicoId, ...extras], profissionalId, f.fim) }));
    };

    const mudarProfissional = (id: number) => {
        setProfissionalId(id);
        const servico = servicos.find(s => s.profissional_ids.length === 0 || s.profissional_ids.includes(id));
        setForm(f => ({
            ...f,
            servicoId: servico?.id ?? 0,
            extras: [],
            fim: abertura
                ? (servico ? fimPara([servico.id], id, f.fim) : addMinutesToTime(abertura.hora, 30))
                : f.fim,
        }));
    };

    // Ao abrir: escolhe o serviço e o profissional iniciais e calcula o término.
    useEffect(() => {
        if (!abertura) return;

        setForm(f => {
            const servicoInicial = servicosDisponiveis.find(servico => servico.id === f.servicoId) ?? servicosDisponiveis[0];
            const profissionalInicial = tipoEntidade === 'profissional' ? (abertura.profissionalId || entidadeId || profissionais[0]?.id || 0) : 0;
            return {
                ...f,
                servicoId: servicoInicial?.id ?? 0,
                extras: [],
                fim: servicoInicial
                    ? addMinutesToTime(abertura.hora, resumoServicos([servicoInicial.id], servicos, profissionalInicial).duracao)
                    : addMinutesToTime(abertura.hora, 30),
            };
        });
        if (tipoEntidade === 'profissional') {
            setProfissionalId(abertura.profissionalId || entidadeId || profissionais[0]?.id || 0);
        }
        setErro(null);
    }, [entidadeId, abertura, profissionais, servicos, servicosDisponiveis, tipoEntidade]);

    // ── Salvar ──────────────────────────────────────────────────────────────
    const salvar = () => {
        const servico = servicos.find(item => item.id === form.servicoId);
        const requerProfissional = servico?.requer_profissional ?? tipoEntidade === 'profissional';
        const requerRecurso = servico?.requer_recurso ?? tipoEntidade === 'recurso';
        if (!abertura || (requerProfissional && !profissionalId) || (requerRecurso && !(tipoEntidade === 'recurso' ? entidadeId : recursoId))) return;
        if (!telefoneValido) {
            setErro('Informe um telefone válido com DDD, por exemplo: 54999999999.');
            return;
        }
        setSalvando(true);
        setErro(null);
        const payload = {
            cliente_nome: form.nome,
            cliente_telefone: normalizePhone(form.tel),
            inicio: `${abertura.data}T${abertura.hora}:00`,
            fim: form.fim
                ? `${abertura.data}T${form.fim}:00`
                : `${abertura.data}T${addMinutesToTime(abertura.hora, 30)}:00`,
            observacoes: form.obs,
            servico_id: form.servicoId || undefined,
            servico_ids: form.servicoId ? [form.servicoId, ...form.extras] : [],
            notificar_cliente: false as boolean,
            ...(form.repetir ? { repetir: form.repetir, repeticoes: form.repeticoes ? Number(form.repeticoes) : null } : {}),
            ...(requerProfissional ? { profissional_id: profissionalId } : {}),
            ...(requerRecurso ? { recurso_id: tipoEntidade === 'recurso' ? entidadeId : recursoId } : {}),
        };

        router.post(route('tenant.agendamentos.store'), payload, {
            onSuccess: () => {
                setAbertura(null);
                setForm(FORM_VAZIO);
                setClientesEncontrados([]);
                setClienteSelecionadoId(null);
                aoSalvar();
            },
            onError: errors => {
                const msg = Object.values(errors)[0] as string;
                setErro(msg ?? 'Erro ao criar agendamento.');
            },
            onFinish: () => setSalvando(false),
        });
    };

    const fechar = () => {
        setAbertura(null);
        setErro(null);
    };

    const podeSalvar = !salvando
        && Boolean(form.nome)
        && telefoneValido
        && !(tipoEntidade === 'profissional' && !profissionalId)
        && !(servicosDisponiveis.length > 0 && !form.servicoId);

    return {
        abertura,
        abrir: setAbertura,
        fechar,
        form,
        setForm,
        telefoneValido,
        clientesEncontrados,
        buscandoCliente,
        clienteSelecionadoId,
        pesquisarCliente,
        selecionarCliente,
        servicosDisponiveis,
        profissionalId,
        mudarProfissional,
        recursoId,
        setRecursoId,
        mudarServico,
        mudarExtras,
        salvando,
        erro,
        podeSalvar,
        salvar,
    };
}

export type NovoAgendamento = ReturnType<typeof useNovoAgendamento>;
