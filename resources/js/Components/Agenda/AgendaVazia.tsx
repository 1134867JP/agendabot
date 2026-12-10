import { Link } from '@inertiajs/react';
import { rotaCadastro } from './Controles';

/** Textos de quando ainda não há quadra/profissional cadastrado. */
const TEXTOS = {
    celular: {
        recurso: {
            titulo: 'Cadastre sua primeira quadra',
            texto: 'Antes de reservar um horário, informe a quadra, o valor e os horários disponíveis.',
            botao: 'Cadastrar quadra',
        },
        profissional: {
            titulo: 'Prepare a agenda',
            texto: 'Cadastre quem atende e defina os horários disponíveis.',
            botao: 'Configurar agenda',
        },
    },
    computador: {
        recurso: {
            titulo: 'Nenhuma quadra cadastrada',
            texto: 'Cadastre a primeira quadra e os horários disponíveis para começar.',
            botao: 'Cadastrar primeira quadra',
        },
        profissional: {
            titulo: 'Nenhum profissional cadastrado',
            texto: 'Cadastre quem atende e os horários disponíveis.',
            botao: 'Criar primeiro profissional',
        },
    },
};

/** Agenda sem ninguém cadastrado: explica e leva para o cadastro. */
export function AgendaVazia({ usaRecursos, tela }: { usaRecursos: boolean; tela: 'celular' | 'computador' }) {
    const t = TEXTOS[tela][usaRecursos ? 'recurso' : 'profissional'];
    const celular = tela === 'celular';

    return (
        <div className={celular
            ? 'flex min-h-[50vh] flex-col items-center justify-center gap-3 px-6 text-center'
            : 'flex flex-1 flex-col items-center justify-center gap-2'}
        >
            <p className="font-medium text-primary">{t.titulo}</p>
            <p className="text-sm text-(--text-3)">{t.texto}</p>
            <Link href={rotaCadastro(usaRecursos)} className={`btn-primary min-h-11 ${celular ? '' : 'mt-2'}`}>
                {t.botao}
            </Link>
        </div>
    );
}
