<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            FDWSeeder::class,
        ]);

        $admUser = User::where('email', 'admin.datasus@ses.mt.gov.br')->first();

        if ($admUser) {
            // 1. Garante ou cria o registro do profissional para o admin
            $professional = $admUser->professional()->firstOrCreate(
                ['user_id' => $admUser->id],
                [
                    'name'         => $admUser->name ?? 'Administrador',
                    'phone'        => '00000000000',
                    'registration' => '000000',
                ]
            );

            // 2. Associa a lotação/tipo 'Administrador', se o DataSUS tiver a tabela de lotações
            if (Schema::hasTable('professional_types')
                && !$professional->types()->where('type', 'Administrador')->exists()) {
                $professional->types()->create([
                    'type' => 'Administrador',
                ]);
            }
        }
    }
}
