<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;

class Orcamento extends Model
{
    protected $connection = 'mongodb';
    protected $collection = 'orcamentos';

    protected $fillable = [
        'os_id',
        'saga_id',
        'cliente_id',
        'itens',
        'valor_total',
        'status',
        'mp_preference_id',
        'mp_init_point',
        'mp_payment_id',
        'data_envio',
        'data_aprovacao',
        'data_pagamento',
        'metadata',
    ];

    protected $casts = [
        'itens' => 'array',
        'metadata' => 'array',
        'valor_total' => 'decimal:2',
        'data_envio' => 'datetime',
        'data_aprovacao' => 'datetime',
        'data_pagamento' => 'datetime',
    ];

    public const STATUS_AGUARDANDO_APROVACAO = 'AGUARDANDO_APROVACAO';
    public const STATUS_APROVADO = 'APROVADO';
    public const STATUS_REPROVADO = 'REPROVADO';
    public const STATUS_PAGO = 'PAGO';
    public const STATUS_CANCELADO = 'CANCELADO';
    public const STATUS_FALHA = 'FALHA';
}
