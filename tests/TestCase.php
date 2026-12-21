<?php

namespace Tests;

use Database\Seeders\FDWSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Rodado pelo RefreshDatabase junto com o migrate:fresh, uma vez por execução.
     */
    protected $seeder = FDWSeeder::class;

    /**
     * Sem transação por teste: o banco auth é acessado por duas sessões (FDW e a
     * conexão "auth"), e uma não enxerga o que a outra ainda não confirmou.
     * Cada teste limpa o que criou no afterEach.
     */
    protected $connectionsToTransact = [];
}
