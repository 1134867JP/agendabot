import { ServicoComboOpcao } from '@/Components/ServicosCombo';
import { PageProps, Agendamento, Recurso, PaginatedData, Tenant } from '@/types';

export interface AgendamentosPageProps extends PageProps {
    tenant: Tenant;
    agendamentos: PaginatedData<Agendamento>;
    recursos: Recurso[];
    profissionais: { id: number; nome: string }[];
    agenda: { profissional: string; profissionais: string; recurso: string; recursos: string; modo: 'profissional' | 'recurso' | 'combinada' };
    servicos: (ServicoComboOpcao & {
        recurso_ids: number[];
        requer_profissional: boolean;
        requer_recurso: boolean;
    })[];
    clienteInicial: { nome: string; telefone: string } | null;
    sinalDisponivel: boolean;
    filtros: {
        data?: string;
        recurso_id?: string;
        status?: string;
        busca?: string;
    };
}
