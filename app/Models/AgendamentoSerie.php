<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Horário fixo de um cliente. Ver SerieAgendamentoService.
 *
 * @property array $modelo
 */
class AgendamentoSerie extends Model
{
    protected $table = 'agendamento_series';

    protected $fillable = [
        'tenant_id', 'cliente_id', 'intervalo_semanas', 'hora', 'modelo',
        'proxima_data', 'termina_em', 'ativa', 'encerrada_em',
    ];

    protected $casts = [
        'modelo' => 'array',
        'proxima_data' => 'date',
        'termina_em' => 'date',
        'ativa' => 'boolean',
        'encerrada_em' => 'datetime',
        'intervalo_semanas' => 'integer',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function agendamentos(): HasMany
    {
        return $this->hasMany(Agendamento::class, 'serie_id');
    }

    /** "Toda semana" / "A cada 2 semanas", para telas e mensagens. */
    public function descricaoFrequencia(): string
    {
        return $this->intervalo_semanas === 1 ? 'Toda semana' : "A cada {$this->intervalo_semanas} semanas";
    }
}
