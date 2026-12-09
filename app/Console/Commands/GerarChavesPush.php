<?php

namespace App\Console\Commands;

use App\Services\Push\WebPush;
use Illuminate\Console\Command;

class GerarChavesPush extends Command
{
    protected $signature = 'push:chaves';

    protected $description = 'Gera o par de chaves VAPID das notificações push do painel';

    public function handle(): int
    {
        [$publica, $privada] = WebPush::gerarChavesVapid();

        $this->info('Coloque estas linhas no .env do servidor e rode php artisan config:cache:');
        $this->newLine();
        $this->line("VAPID_PUBLIC_KEY={$publica}");
        $this->line("VAPID_PRIVATE_KEY={$privada}");
        $this->newLine();
        $this->warn('Gere uma vez só. Trocar as chaves desliga as notificações de todos os aparelhos já ativados.');

        return self::SUCCESS;
    }
}
