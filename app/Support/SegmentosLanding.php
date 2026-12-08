<?php

namespace App\Support;

/**
 * Páginas de venda por ramo (/para/{segmento}). O texto mora no front
 * (Pages/Segmento.tsx); aqui fica o que o servidor precisa saber: quais
 * endereços existem, qual tipo de negócio vem marcado no cadastro e o título
 * e a descrição da prévia do link (WhatsApp e Google não rodam o JavaScript).
 */
final class SegmentosLanding
{
    public const LISTA = [
        'clinicas' => [
            'tipo_servico' => 'clinica',
            'titulo' => 'Agendamento de consultas pelo WhatsApp para clínicas e consultórios',
            'descricao' => 'O paciente marca, remarca e confirma a consulta sozinho pelo WhatsApp. Você atende sem parar a sessão para responder mensagem.',
        ],
        'barbearias' => [
            'tipo_servico' => 'barbeiro',
            'titulo' => 'Agendamento pelo WhatsApp para barbearias',
            'descricao' => 'O cliente escolhe o barbeiro e o horário pelo WhatsApp e recebe a confirmação na hora. Você continua cortando.',
        ],
        'esteticas' => [
            'tipo_servico' => 'estetica',
            'titulo' => 'Agendamento pelo WhatsApp para estética, manicure e spa',
            'descricao' => 'A cliente marca o procedimento pelo WhatsApp, recebe lembrete e confirma. Você não precisa largar o que está fazendo.',
        ],
        'quadras' => [
            'tipo_servico' => 'quadra',
            'titulo' => 'Reserva de quadras pelo WhatsApp: futsal, beach tennis e padel',
            'descricao' => 'O time pergunta, vê os horários livres e reserva sozinho, inclusive de madrugada. Você só confere a agenda.',
        ],
    ];

    /** @return list<string> */
    public static function slugs(): array
    {
        return array_keys(self::LISTA);
    }

    /** @return array{tipo_servico: string, titulo: string, descricao: string}|null */
    public static function encontrar(string $segmento): ?array
    {
        return self::LISTA[$segmento] ?? null;
    }
}
