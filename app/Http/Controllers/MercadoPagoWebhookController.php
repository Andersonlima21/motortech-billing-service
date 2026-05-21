<?php

namespace App\Http\Controllers;

use App\Services\OrcamentoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class MercadoPagoWebhookController extends Controller
{
    public function __construct(private readonly OrcamentoService $service) {}

    /**
     * Endpoint configurado em config('mercadopago.notification_url').
     * MP envia: { "action": "payment.updated", "data": { "id": "..." }, "type": "payment" }
     */
    public function handle(Request $request): JsonResponse
    {
        $payload = $request->all();
        Log::info('MP webhook received', $payload);

        try {
            $this->verifySignature($request);

            $type = (string) ($payload['type'] ?? $payload['topic'] ?? '');
            if (! in_array($type, ['payment', 'merchant_order'], true)) {
                return response()->json(['ok' => true, 'ignored' => true]);
            }

            if ($type === 'payment' && ! empty($payload['data']['id'])) {
                $this->service->processarNotificacaoMp($payload);
            }
        } catch (Throwable $e) {
            Log::error('MP webhook erro', ['error' => $e->getMessage()]);

            return response()->json(['ok' => false, 'error' => $e->getMessage()], 500);
        }

        return response()->json(['ok' => true]);
    }

    private function verifySignature(Request $request): void
    {
        $secret = (string) config('mercadopago.webhook_secret');
        if ($secret === '') {
            return;
        }

        $signature = (string) $request->header('x-signature', '');
        $requestId = (string) $request->header('x-request-id', '');
        $dataId = (string) ($request->query('data.id') ?? $request->input('data.id', ''));

        if ($signature === '' || $requestId === '' || $dataId === '') {
            return;
        }

        $parts = collect(explode(',', $signature))->mapWithKeys(function ($p) {
            [$k, $v] = array_pad(explode('=', trim($p), 2), 2, '');

            return [trim($k) => trim($v)];
        });

        $ts = (string) $parts->get('ts', '');
        $v1 = (string) $parts->get('v1', '');

        $manifest = "id:{$dataId};request-id:{$requestId};ts:{$ts};";
        $hmac = hash_hmac('sha256', $manifest, $secret);

        if (! hash_equals($hmac, $v1)) {
            throw new \RuntimeException('Assinatura Mercado Pago inválida.');
        }
    }
}
