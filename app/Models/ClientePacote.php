<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Pacote vendido a um cliente. As sessões usadas não são guardadas: são os
 * agendamentos ligados ao pacote que não foram cancelados (cancelar devolve
 * a sessão; falta consome).
 */
class ClientePacote extends Model
{
    protected $fillable = [
        'tenant_id', 'cliente_id', 'pacote_id', 'servico_id', 'nome',
        'sessoes_total', 'valor_pago', 'comprado_em', 'expira_em',
    ];

    protected $casts = [
        'sessoes_total' => 'integer',
        'valor_pago' => 'float',
        'comprado_em' => 'date',
        'expira_em' => 'date',
    ];

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function servico(): BelongsTo
    {
        return $this->belongsTo(Servico::class);
    }

    public function agendamentos(): HasMany
    {
        return $this->hasMany(Agendamento::class);
    }

    /** Adiciona `sessoes_usadas` (agendamentos não cancelados). */
    public function scopeComUso(Builder $query): Builder
    {
        return $query->withCount(['agendamentos as sessoes_usadas' => fn ($q) => $q->where('status', '!=', 'cancelado')]);
    }

    public function sessoesUsadas(): int
    {
        return $this->sessoes_usadas ?? $this->agendamentos()->where('status', '!=', 'cancelado')->count();
    }

    public function saldo(): int
    {
        return max(0, $this->sessoes_total - $this->sessoesUsadas());
    }

    public function valeEm(CarbonInterface $data): bool
    {
        return $this->expira_em === null || $data->copy()->startOfDay()->lte($this->expira_em);
    }

    /** Parte do valor pago que corresponde a uma sessão (para faturamento e comissão). */
    public function valorPorSessao(): float
    {
        return $this->sessoes_total > 0 ? round($this->valor_pago / $this->sessoes_total, 2) : 0.0;
    }
}
