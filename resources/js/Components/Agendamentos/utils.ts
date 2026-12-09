import { corDaEquipe } from '@/lib/coresEquipe';
import { Agendamento } from '@/types';

export const STATUS_BADGE: Record<string, string> = {
    confirmado: "badge-green",
    agendado: "badge-green",
    cancelado: "badge-red",
    concluido: "badge-gray",
};
export const STATUS_LABEL: Record<string, string> = {
    confirmado: "Confirmado",
    agendado: "Confirmado",
    cancelado: "Cancelado",
    concluido: "Concluído",
};

/** Falta fica com status "concluido" + no_show; na lista aparece como "Faltou". */
export function statusBadge(a: Agendamento): string {
    return a.no_show ? "badge-amber" : (STATUS_BADGE[a.status] ?? "badge-gray");
}
export function statusLabel(a: Agendamento): string {
    return a.no_show ? "Faltou" : (STATUS_LABEL[a.status] ?? a.status);
}

export function fmtDt(iso: string) {
    return new Date(iso).toLocaleString("pt-BR", {
        day: "2-digit",
        month: "2-digit",
        year: "2-digit",
        hour: "2-digit",
        minute: "2-digit",
        timeZone: "America/Sao_Paulo",
    });
}
export function duracaoMin(a: string, b: string) {
    return Math.round((new Date(b).getTime() - new Date(a).getTime()) / 60000);
}

export const RECURSO_CORES = [
    "#5cc98f",
    "#818cf8",
    "#f59e0b",
    "#f472b6",
    "#38bdf8",
    "#a3e635",
];

export function nomeRecurso(a: Agendamento) {
    return a.recurso?.nome ?? a.profissional?.nome ?? "Sem profissional";
}

export function corRecurso(a: Agendamento) {
    // Mesma cor do calendário: a do profissional; sem profissional, a do espaço.
    return corDaEquipe(a.profissional?.id ?? a.recurso?.id).accent;
}

/** Dia e mês abreviado para o selo de data ("10" e "dez"), no fuso do Brasil. */
export function partesData(iso: string): { dia: string; mes: string } {
    const d = new Date(iso);
    return {
        dia: d.toLocaleDateString("pt-BR", { day: "2-digit", timeZone: "America/Sao_Paulo" }),
        mes: d.toLocaleDateString("pt-BR", { month: "short", timeZone: "America/Sao_Paulo" }).replace(".", ""),
    };
}

export function fmtHora(iso: string) {
    return new Date(iso).toLocaleTimeString("pt-BR", {
        hour: "2-digit",
        minute: "2-digit",
        timeZone: "America/Sao_Paulo",
    });
}
