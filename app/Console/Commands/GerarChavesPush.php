<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;

class GerarChavesPush extends Command
{
    protected $signature = 'push:gerar-chaves';

    protected $description = 'Gera o par de chaves VAPID para as notificações push do painel';

    public function handle(): int
    {
        $chaves = VAPID::createVapidKeys();

        $this->line('Adicione ao .env (e não troque depois: os aparelhos inscritos deixariam de receber):');
        $this->newLine();
        $this->line('VAPID_PUBLIC_KEY='.$chaves['publicKey']);
        $this->line('VAPID_PRIVATE_KEY='.$chaves['privateKey']);

        return self::SUCCESS;
    }
}
