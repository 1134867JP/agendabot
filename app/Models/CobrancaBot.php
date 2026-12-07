<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Taxa mensal dos agendamentos feitos pelo bot de um estabelecimento.
 *
 * Status:
 * - pendente: cobrança criada no Asaas, aguardando pagamento;
 * - pago: Asaas confirmou o pagamento;
 * - vencido: passou do vencimento sem pagamento;
 * - falhou: o Asaas não criou a cobrança (o job tenta de novo);
 * - isento: estabelecimento isento, uso só registrado;
 * - dispensado: valor do mês abaixo do mínimo de cobrança do Asaas.
 */
class CobrancaBot extends Model
{
    public const STATUS = ['pendente', 'pago', 'vencido', 'falhou', 'isento', 'dispensado'];

    /** Prefixo do externalReference enviado ao Asaas: cobranca_bot_{id}. */
    public const PREFIXO_REFERENCIA = 'cobranca_bot_';

    protected $table = 'cobrancas_bot';

    protected $fillable = [
        'tenant_id',
        'periodo',
        'quantidade_agendamentos',
        'valor_total',
        'asaas_charge_id',
        'status',
    ];

    protected $casts = [
        'valor_total' => 'decimal:2',
        'quantidade_agendamentos' => 'integer',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function referenciaAsaas(): string
    {
        return self::PREFIXO_REFERENCIA.$this->id;
    }
}
