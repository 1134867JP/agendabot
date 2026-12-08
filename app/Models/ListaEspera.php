<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Pessoa esperando um horário. Sem serviço/profissional/data/faixa de horário
 * significa "qualquer": o primeiro horário cancelado serve.
 */
class ListaEspera extends Model
{
    public const STATUS_AGUARDANDO = 'aguardando';

    public const STATUS_OFERECIDO = 'oferecido';

    public const STATUS_ATENDIDO = 'atendido';

    /** O período desejado passou sem vaga. */
    public const STATUS_EXPIRADO = 'expirado';

    public const STATUS_CANCELADO = 'cancelado';

    protected $table = 'lista_espera';

    protected $fillable = [
        'tenant_id', 'cliente_id', 'profissional_id', 'servico_id', 'cliente_nome', 'cliente_telefone',
        'data_inicial', 'data_final', 'hora_inicio', 'hora_fim', 'status', 'agendamento_id',
    ];

    protected $casts = ['data_inicial' => 'date', 'data_final' => 'date'];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function profissional(): BelongsTo
    {
        return $this->belongsTo(Profissional::class);
    }

    public function servico(): BelongsTo
    {
        return $this->belongsTo(Servico::class);
    }

    public function agendamento(): BelongsTo
    {
        return $this->belongsTo(Agendamento::class);
    }

    public function ofertas(): HasMany
    {
        return $this->hasMany(ListaEsperaOferta::class);
    }

    /** "15/12 a 18/12", "a partir de 15/12", "até 18/12", "15/12" ou null (qualquer dia). */
    public function periodoTexto(): ?string
    {
        $inicial = $this->data_inicial?->format('d/m');
        $final = $this->data_final?->format('d/m');

        return match (true) {
            $inicial && $final && $inicial !== $final => "{$inicial} a {$final}",
            (bool) ($inicial ?? $final) => $inicial ?? "até {$final}",
            default => null,
        };
    }

    /** "09:00 às 12:00", "a partir das 14:00", "até as 12:00" ou null (qualquer horário). */
    public function faixaTexto(): ?string
    {
        $inicio = $this->hora_inicio ? substr($this->hora_inicio, 0, 5) : null;
        $fim = $this->hora_fim ? substr($this->hora_fim, 0, 5) : null;

        return match (true) {
            $inicio && $fim => "{$inicio} às {$fim}",
            (bool) $inicio => "a partir das {$inicio}",
            (bool) $fim => "até as {$fim}",
            default => null,
        };
    }
}
