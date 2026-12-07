<?php

namespace App\Support;

/**
 * Endereços que nunca podem virar o slug de um estabelecimento. A página
 * pública de agendamento mora em /{slug}, então qualquer caminho de primeiro
 * nível usado (ou que possa vir a ser usado) pelo sistema fica reservado aqui.
 * O teste PaginaPublicaSlugTest garante que toda rota registrada está na lista.
 */
final class SlugsReservados
{
    public const LISTA = [
        // Rotas existentes
        'admin', 'agendar', 'api', 'asaas', 'assinar', 'cadastro', 'confirm-password',
        'dashboard', 'email', 'forgot-password', 'health', 'login', 'logout', 'monitor',
        'painel', 'password', 'precos', 'privacidade', 'profile', 'register', 'renovar',
        'reserva', 'reset-password', 'superadmin', 'tenants', 'termos', 'up',
        'verify-email', 'webhook', 'webhooks',
        // Arquivos e pastas públicas
        'build', 'images', 'storage', 'favicon', 'robots', 'assets', 'static', 'public',
        'vendor', 'sanctum', 'telescope', 'horizon', 'pulse', 'livewire',
        // Nomes que podem virar páginas do produto
        'agendou', 'agendabot', 'ajuda', 'app', 'blog', 'cadastrar', 'checkout', 'conta',
        'contato', 'convite', 'convites', 'entrar', 'planos', 'sair', 'sobre', 'suporte',
        'www', 'novo', 'precos-e-planos',
    ];

    /**
     * Restrição da rota /{slug}: um slug válido que não seja reservado. Assim um
     * caminho reservado nem chega à página pública (ex.: /storage/agendar).
     */
    public static function padraoRota(): string
    {
        $reservados = implode('|', array_map(fn (string $s) => preg_quote($s, '#'), self::LISTA));

        return '(?!(?i:'.$reservados.')(?:/|$))[A-Za-z0-9]+(?:-[A-Za-z0-9]+)*';
    }

    public static function contem(?string $slug): bool
    {
        return $slug !== null && in_array(strtolower(trim($slug)), self::LISTA, true);
    }
}
