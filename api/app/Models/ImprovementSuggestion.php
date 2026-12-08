<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Sugestão de melhoria anotada pela equipe no painel admin (para não perder pedidos dos clientes). */
class ImprovementSuggestion extends Model
{
    use BelongsToTenant, HasUuids;

    public const TARGETS = [
        'passenger' => 'App do passageiro',
        'driver' => 'App do motorista',
        'admin' => 'Painel admin',
        'all' => 'Todos / geral',
    ];

    public const PRIORITIES = [
        'high' => 'Alta',
        'medium' => 'Média',
        'low' => 'Baixa',
    ];

    public const STATUSES = [
        'new' => 'Nova',
        'analyzing' => 'Em análise',
        'approved' => 'Aprovada',
        'in_progress' => 'Em desenvolvimento',
        'implemented' => 'Implementada (falta testar)',
        'delivered' => 'Entregue',
        'discarded' => 'Descartada',
    ];

    protected $fillable = [
        'tenant_id', 'title', 'description', 'target', 'requested_by', 'priority', 'status', 'internal_notes',
    ];
}
