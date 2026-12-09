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
        // Rotas existentes, arquivos públicos e nomes que podem virar páginas do produto.
        'admin',
        'agendar',
        'api',
        'asaas',
        'assinar',
        'cadastro',
        'dashboard',
        'email',
        'erros-frontend',
        'health',
        'login',
        'logout',
        'monitor',
        'painel',
        'para',
        'precos',
        'privacidade',
        'profile',
        'register',
        'renovar',
        'reserva',
        'superadmin',
        'tenants',
        'termos',
        'up',
        'verify-email',
        'webhook',
        'webhooks',
        'meta',
        'build',
        'images',
        'storage',
        'favicon',
        'robots',
        'robots.txt',
        'sitemap',
        'sitemap.xml',
        'assets',
        'static',
        'public',
        'vendor',
        'sanctum',
        'telescope',
        'horizon',
        'pulse',
        'livewire',
        'agendou',
        'agendabot',
        'ajuda',
        'app',
        'blog',
        'cadastrar',
        'checkout',
        'conta',
        'contato',
        'convite',
        'convites',
        'entrar',
        'planos',
        'sair',
        'sobre',
        'suporte',
        'www',
        'novo',
        'precos-e-planos',
        // Rotas de senha do Breeze (ficam por último, uma por linha).
        'confirm-password',
        'forgot-password',
        'reset-password',
        'password',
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
