<?php

namespace App\Http\Controllers;

use App\Models\Orcamento;
use App\Services\OrcamentoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrcamentoController extends Controller
{
    public function __construct(private readonly OrcamentoService $service) {}

    public function show(string $id): JsonResponse
    {
        $orc = Orcamento::find($id);
        if (! $orc) {
            return response()->json(['success' => false, 'message' => 'Orcamento nao encontrado'], 404);
        }

        return response()->json(['success' => true, 'data' => $orc]);
    }

    public function byOs(int $osId): JsonResponse
    {
        $orc = Orcamento::where('os_id', $osId)->orderByDesc('created_at')->first();
        if (! $orc) {
            return response()->json(['success' => false, 'message' => 'Nenhum orcamento para esta OS'], 404);
        }

        return response()->json(['success' => true, 'data' => $orc]);
    }

    public function list(Request $request): JsonResponse
    {
        $query = Orcamento::query();
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        return response()->json(['success' => true, 'data' => $query->orderByDesc('created_at')->limit(100)->get()]);
    }

    /**
     * Endpoint interno — permite forçar criação de orçamento (útil para testes/debug).
     * Em produção, o fluxo normal é o consumer RabbitMQ via comando saga.budget.create.
     */
    public function criar(Request $request): JsonResponse
    {
        $payload = $request->validate([
            'os_id' => 'required|integer',
            'saga_id' => 'required|string',
            'cliente_id' => 'required|integer',
            'cliente_email' => 'nullable|email',
            'itens' => 'required|array|min:1',
            'itens.*.title' => 'required|string',
            'itens.*.quantity' => 'required|integer|min:1',
            'itens.*.unit_price' => 'required|numeric|min:0',
        ]);

        $orc = $this->service->criar($payload);

        return response()->json(['success' => true, 'data' => $orc], 201);
    }
}
