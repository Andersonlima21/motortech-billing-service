<?php

uses(Tests\TestCase::class)->in('Feature');

/**
 * Helper que pula o teste/cenario quando o MongoDB nao esta disponivel
 * (ex.: ambiente CI sem servico Mongo, dev sem docker subido).
 * Mantem a suite verde em pipelines minimas e ainda permite rodar BDD completo localmente.
 */
function skipOnMongoUnavailable(): void
{
    try {
        \Illuminate\Support\Facades\DB::connection('mongodb')->getMongoClient()->listDatabases();
    } catch (\Throwable $e) {
        test()->markTestSkipped('MongoDB indisponivel: '.$e->getMessage());
    }
}

expect()->extend('toBeDefined', fn () => $this->not()->toBeNull());

uses()->beforeEach(function () {
})->in('Feature');
