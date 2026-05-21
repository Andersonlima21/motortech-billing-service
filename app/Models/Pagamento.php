<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;

class Pagamento extends Model
{
    protected $connection = 'mongodb';
    protected $collection = 'pagamentos';

    protected $fillable = [
        'orcamento_id',
        'os_id',
        'saga_id',
        'mp_payment_id',
        'mp_preference_id',
        'status',
        'status_detail',
        'valor',
        'metodo',
        'payload',
        'data_pagamento',
        'data_reembolso',
    ];

    protected $casts = [
        'payload' => 'array',
        'valor' => 'decimal:2',
        'data_pagamento' => 'datetime',
        'data_reembolso' => 'datetime',
    ];

    public const STATUS_PENDENTE = 'PENDENTE';
    public const STATUS_APROVADO = 'APROVADO';
    public const STATUS_REJEITADO = 'REJEITADO';
    public const STATUS_REEMBOLSADO = 'REEMBOLSADO';
}
