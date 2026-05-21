<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

class HealthController extends Controller
{
    public function index(): JsonResponse
    {
        $checks = [
            'service' => 'billing-service',
            'mongodb' => 'unknown',
            'rabbitmq' => 'configured',
            'mercadopago' => config('mercadopago.access_token') ? 'configured' : 'missing',
        ];

        try {
            DB::connection('mongodb')->getMongoClient()->listDatabases();
            $checks['mongodb'] = 'ok';
        } catch (Throwable $e) {
            $checks['mongodb'] = 'error: '.$e->getMessage();
        }

        return response()->json($checks);
    }
}
