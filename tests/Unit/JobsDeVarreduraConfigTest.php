<?php

namespace Tests\Unit;

use App\Jobs\AlertarSemConfirmacaoJob;
use App\Jobs\EnviarLembretesJob;
use App\Jobs\ExpirarOfertasListaEsperaJob;
use App\Jobs\SendAppointmentConfirmationsJob;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Estes quatro jobs agendados rodam no worker interativo (--tries=3, retry_after de 90s). Sem
 * $tries/$timeout explícitos eles seriam reexecutados 3x ao falhar (o scheduler já os redispara no
 * próximo ciclo) e um travamento prenderia o worker que responde os clientes.
 *
 * Cobre só estes quatro; não é uma regra aplicada a todos os jobs (alguns, mais antigos, ainda não
 * declaram $timeout).
 */
class JobsDeVarreduraConfigTest extends TestCase
{
    private const RETRY_AFTER_PADRAO = 90;

    public static function jobs(): array
    {
        return [
            'lembretes' => [EnviarLembretesJob::class],
            'confirmações' => [SendAppointmentConfirmationsJob::class],
            'sem confirmação' => [AlertarSemConfirmacaoJob::class],
            'ofertas da lista de espera' => [ExpirarOfertasListaEsperaJob::class],
        ];
    }

    #[DataProvider('jobs')]
    public function test_job_nao_e_reexecutado_e_tem_timeout_menor_que_o_retry_after(string $classe): void
    {
        $job = (new \ReflectionClass($classe))->newInstanceWithoutConstructor();

        $this->assertSame(1, $job->tries, "{$classe} deve ter \$tries = 1");
        $this->assertGreaterThan(0, $job->timeout);
        $this->assertLessThan(self::RETRY_AFTER_PADRAO, $job->timeout, "{$classe}: \$timeout deve ficar abaixo do retry_after");
    }
}
