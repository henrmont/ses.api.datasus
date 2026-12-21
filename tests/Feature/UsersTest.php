<?php

require_once __DIR__ . '/../Support/DatasusTestHelpers.php';

use App\Models\Module;
use App\Models\Professional;
use App\Models\User;
use App\Services\AuditService;
use App\Services\UserService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\PermissionRegistrar;

/**
 * O endpoint responde só true/false (JSON válido), mas o ->json() do Laravel
 * trata "false" como JSON inválido; por isso o corpo é lido direto.
 */
function datasusBoolResponse($response): bool
{
    $response->assertOk();

    $value = json_decode($response->getContent(), false, 512, JSON_THROW_ON_ERROR);
    expect($value)->toBeBool();

    return $value;
}

describe('Rotas de usuários da api.datasus', function () {
    beforeEach(function () {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        app()->forgetInstance(UserService::class);
        app()->bind(UserService::class, fn ($app) => new UserService($app->make(AuditService::class)));

        $this->trackedUserIds = [];
        $this->trackedRoleIds = [];
        $this->trackedModuleIds = [];

        $this->module = datasusModule();

        $this->permissions = [
            'list'     => datasusPermission('datasus/usuário listar'),
            'create'   => datasusPermission('datasus/usuário criar'),
            'update'   => datasusPermission('datasus/usuário atualizar'),
            'delete'   => datasusPermission('datasus/usuário deletar'),
            'lock'     => datasusPermission('datasus/usuário travar'),
            'validate' => datasusPermission('datasus/usuário validar'),
        ];

        $this->actor = datasusUser(['module_id' => $this->module->id]);
        $this->trackedUserIds[] = $this->actor->id;
        datasusLinkUserToModule($this->actor, $this->module);
        $this->actor->givePermissionTo(array_map(fn ($p) => $p->name, $this->permissions));
    });

    afterEach(function () {
        datasusCleanupUsers($this->trackedUserIds);
        datasusCleanupRolesAndPermissions($this->trackedRoleIds);

        if ($this->trackedModuleIds !== []) {
            DB::connection('auth')->table('user_modules')->whereIn('module_id', $this->trackedModuleIds)->delete();
            DB::connection('auth')->table('modules')->whereIn('id', $this->trackedModuleIds)->delete();
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        app()->forgetInstance(UserService::class);
    });

    it('bloqueia acesso com 400 quando /api/auth/me falha', function () {
        datasusFailAuthApi();

        datasusRequest($this->withToken('invalid-token'), 'UserController@getMe')
            ->assertStatus(400)
            ->assertJson(['error' => 'API request failed']);
    });

    it('bloqueia acesso com 403 quando o usuário não tem permissão', function () {
        $restricted = datasusUser();
        $target = datasusUser();
        array_push($this->trackedUserIds, $restricted->id, $target->id);

        $client = fn () => datasusActingAs($restricted);

        datasusRequest($client(), 'UserController@getUsers')->assertForbidden();
        datasusRequest($client(), 'UserController@getRoles')->assertForbidden();
        datasusRequest($client(), 'UserController@emailUserExists', ['email' => 'a@b.com'])->assertForbidden();
        datasusRequest($client(), 'UserController@createUser')->assertForbidden();
        datasusRequest($client(), 'UserController@updateUser', ['user' => $target])->assertForbidden();
        datasusRequest($client(), 'UserController@deleteUser', ['user' => $target])->assertForbidden();
        datasusRequest($client(), 'UserController@lockUser', ['user' => $target])->assertForbidden();
        datasusRequest($client(), 'UserController@validateUser', ['user' => $target])->assertForbidden();
        datasusRequest($client(), 'UserController@rolesUser', ['user' => $target])->assertForbidden();
    });

    it('retorna o usuário autenticado com regras, permissões e profissional', function () {
        $role = datasusRole('datasus-gestor');
        $this->trackedRoleIds[] = $role->id;
        $role->givePermissionTo($this->permissions['list']);
        $this->actor->assignRole($role);

        $professional = datasusProfessional(['user_id' => $this->actor->id, 'name' => 'Gestor DataSUS']);

        if (datasusHasProfessionalTypes()) {
            $professional->types()->create(['type' => 'gestor']);
        }

        datasusRequest(datasusActingAs($this->actor), 'UserController@getMe')
            ->assertOk()
            ->assertJsonPath('id', $this->actor->id)
            ->assertJsonPath('professional.name', 'Gestor DataSUS')
            ->assertJsonStructure(['id', 'email', 'roles' => [['permissions']], 'professional']);
    });

    it('lista usuários do módulo DataSUS sem o admin e só regras datasus*', function () {
        $operator = datasusUser(['email' => 'operador@datasus.test', 'module_id' => $this->module->id]);
        $admin = datasusUser(['email' => 'admin.datasus@ses.mt.gov.br', 'module_id' => $this->module->id]);
        $outsider = datasusUser(['email' => 'outro@modulo.test', 'module_id' => null]);
        array_push($this->trackedUserIds, $operator->id, $admin->id, $outsider->id);

        datasusLinkUserToModule($operator, $this->module);
        datasusLinkUserToModule($admin, $this->module);
        datasusProfessional(['user_id' => $operator->id, 'name' => 'Operador DataSUS']);

        $emails = collect(
            datasusRequest(datasusActingAs($this->actor), 'UserController@getUsers')->assertOk()->json()
        )->pluck('email');

        expect($emails)
            ->toContain('operador@datasus.test')
            ->not->toContain('admin.datasus@ses.mt.gov.br')
            ->not->toContain('outro@modulo.test');

        $datasusRole = datasusRole('datasus-auditor');
        $foreignRole = datasusRole('tfd-auditor-externo');
        array_push($this->trackedRoleIds, $datasusRole->id, $foreignRole->id);

        $roleNames = collect(
            datasusRequest(datasusActingAs($this->actor), 'UserController@getRoles')->assertOk()->json()
        )->pluck('name');

        expect($roleNames)->toContain('datasus-auditor')->not->toContain('tfd-auditor-externo');
    });

    it('verifica se o e-mail já existe no módulo, ignorando o e-mail atual na edição', function () {
        $existing = datasusUser(['email' => 'joao@datasus.test', 'module_id' => $this->module->id]);
        $this->trackedUserIds[] = $existing->id;
        datasusLinkUserToModule($existing, $this->module);

        // Normaliza caixa e espaços antes de comparar.
        expect(datasusBoolResponse(datasusRequest(datasusActingAs($this->actor), 'UserController@emailUserExists', [
            'email' => ' JOAO@datasus.test ',
        ])))->toBeTrue();

        expect(datasusBoolResponse(datasusRequest(datasusActingAs($this->actor), 'UserController@emailUserExists', [
            'email'        => 'joao@datasus.test',
            'currentEmail' => 'joao@datasus.test',
        ])))->toBeFalse();

        expect(datasusBoolResponse(datasusRequest(datasusActingAs($this->actor), 'UserController@emailUserExists', [
            'email' => 'livre@datasus.test',
        ])))->toBeFalse();
    });

    it('cria usuário novo no módulo com profissional, senha padrão e auditoria', function () {
        Log::spy();

        $email = 'novo.' . uniqid() . '@datasus.test';
        $payload = [
            'email'        => $email,
            'name'         => '  Dra. Ana Souza  ',
            'phone'        => '65988887777',
            'registration' => 'MAT-1020',
        ];

        if (datasusHasProfessionalTypes()) {
            $payload['types'] = ['analista', 'gestor'];
        }

        datasusRequest(datasusActingAs($this->actor), 'UserController@createUser', [], $payload)
            ->assertCreated()
            ->assertJson(['message' => 'Usuário criado com sucesso.']);

        $created = DB::connection('auth')->table('users')->where('email', $email)->first();
        expect($created)->not->toBeNull();
        $this->trackedUserIds[] = $created->id;

        expect((int) $created->module_id)->toBe($this->module->id);
        expect(Hash::check(config('services.users.default_password', '3c0#54ud3#m7'), $created->password))->toBeTrue();

        $professional = Professional::where('user_id', $created->id)->first();
        expect($professional)->not->toBeNull()
            ->and($professional->name)->toBe('Dra. Ana Souza')
            ->and($professional->phone)->toBe('65988887777')
            ->and($professional->registration)->toBe('MAT-1020');

        if (datasusHasProfessionalTypes()) {
            expect($professional->types()->pluck('type')->all())->toEqualCanonicalizing(['analista', 'gestor']);
        }

        Log::shouldHaveReceived('info')->withArgs(
            fn (string $message, array $context) => str_contains($message, 'createUser')
                && ($context['target_email'] ?? null) === $email
                && array_key_exists('ip', $context)
        )->once();
    });

    it('associa usuário já existente ao módulo sem duplicar na tabela users', function () {
        $existing = datasusUser(['email' => 'existente@datasus.test', 'is_valid' => false, 'module_id' => null]);
        $this->trackedUserIds[] = $existing->id;

        datasusRequest(datasusActingAs($this->actor), 'UserController@createUser', [], [
            'email'        => 'existente@datasus.test',
            'name'         => 'Analista Existente',
            'phone'        => '65977776666',
            'registration' => 'MAT-2020',
        ])->assertCreated();

        expect(User::where('email', 'existente@datasus.test')->count())->toBe(1);

        $existing->refresh();
        expect((bool) $existing->is_valid)->toBeTrue()
            ->and((int) $existing->module_id)->toBe($this->module->id);
    });

    it('retorna 400 sem gravar nada quando faltam dados obrigatórios do profissional', function () {
        $email = 'incompleto.' . uniqid() . '@datasus.test';

        datasusRequest(datasusActingAs($this->actor), 'UserController@createUser', [], [
            'email' => $email,
            'name'  => 'Sem Telefone',
        ])->assertStatus(400);

        // A transação nas duas conexões precisa desfazer o usuário criado no auth.
        expect(DB::connection('auth')->table('users')->where('email', $email)->exists())->toBeFalse();
    });

    it('atualiza os dados do profissional', function () {
        $target = datasusUser(['module_id' => $this->module->id]);
        $this->trackedUserIds[] = $target->id;

        $professional = datasusProfessional(['user_id' => $target->id, 'name' => 'Nome Antigo']);

        if (datasusHasProfessionalTypes()) {
            $professional->types()->createMany([['type' => 'analista'], ['type' => 'auditor']]);
        }

        $payload = ['name' => 'Nome Atualizado', 'phone' => '65911112222', 'registration' => 'MAT-999'];

        if (datasusHasProfessionalTypes()) {
            $payload['types'] = ['coordenador'];
        }

        datasusRequest(datasusActingAs($this->actor), 'UserController@updateUser', ['user' => $target], $payload)
            ->assertOk()
            ->assertJson(['message' => 'Usuário atualizado com sucesso.']);

        $professional->refresh();
        expect($professional->name)->toBe('Nome Atualizado')
            ->and($professional->phone)->toBe('65911112222')
            ->and($professional->registration)->toBe('MAT-999');

        if (datasusHasProfessionalTypes()) {
            expect($professional->types()->pluck('type')->all())->toBe(['coordenador']);
        }
    });

    it('alterna trava (is_editable) e validação (is_valid) do usuário no módulo', function () {
        $target = datasusUser(['module_id' => $this->module->id, 'is_valid' => true]);
        $this->trackedUserIds[] = $target->id;
        datasusLinkUserToModule($target, $this->module, ['is_editable' => true, 'is_valid' => true]);

        $link = fn () => DB::connection(datasusUserModuleConnection())->table('user_modules')
            ->where('user_id', $target->id)
            ->where('module_id', $this->module->id)
            ->first();

        datasusRequest(datasusActingAs($this->actor), 'UserController@lockUser', ['user' => $target])
            ->assertOk()
            ->assertJson(['message' => 'Usuário travado com sucesso.']);
        expect((bool) $link()->is_editable)->toBeFalse();

        datasusRequest(datasusActingAs($this->actor), 'UserController@lockUser', ['user' => $target])
            ->assertOk()
            ->assertJson(['message' => 'Usuário destravado com sucesso.']);
        expect((bool) $link()->is_editable)->toBeTrue();

        datasusRequest(datasusActingAs($this->actor), 'UserController@validateUser', ['user' => $target])
            ->assertOk()
            ->assertJson(['message' => 'Usuário invalidado com sucesso.']);

        $target->refresh();
        expect($target->module_id)->toBeNull()
            ->and((bool) $target->is_valid)->toBeFalse();

        datasusRequest(datasusActingAs($this->actor), 'UserController@validateUser', ['user' => $target])
            ->assertOk()
            ->assertJson(['message' => 'Usuário validado com sucesso.']);
        expect((bool) $target->fresh()->is_valid)->toBeTrue();
    });

    it('invalidar no DataSUS não apaga o módulo ativo de outro módulo', function () {
        $otherModule = Module::forceCreate([
            'id'          => datasusNextId(Module::class),
            'name'        => 'outro-modulo-teste-' . uniqid(),
            'description' => 'Módulo temporário de teste',
            'url'         => '/outro-modulo-teste',
        ]);
        $this->trackedModuleIds[] = $otherModule->id;
        datasusSyncAuthSequence('modules');
        $otherModuleId = $otherModule->id;

        $target = datasusUser(['module_id' => $otherModuleId, 'is_valid' => true]);
        $this->trackedUserIds[] = $target->id;
        datasusLinkUserToModule($target, $this->module, ['is_valid' => true]);

        datasusRequest(datasusActingAs($this->actor), 'UserController@validateUser', ['user' => $target])->assertOk();

        expect((int) $target->fresh()->module_id)->toBe($otherModuleId);
    });

    it('remove o vínculo com o módulo e invalida o usuário sem outros módulos', function () {
        $target = datasusUser(['module_id' => $this->module->id, 'is_valid' => true]);
        $this->trackedUserIds[] = $target->id;
        datasusLinkUserToModule($target, $this->module);
        datasusProfessional(['user_id' => $target->id, 'name' => 'Profissional Remover']);

        datasusRequest(datasusActingAs($this->actor), 'UserController@deleteUser', ['user' => $target])
            ->assertOk()
            ->assertJson(['message' => 'Usuário excluído com sucesso.']);

        $this->assertDatabaseMissing('user_modules', [
            'user_id'   => $target->id,
            'module_id' => $this->module->id,
        ], datasusUserModuleConnection());

        expect(Professional::where('user_id', $target->id)->exists())->toBeFalse();

        $target->refresh();
        expect($target->module_id)->toBeNull()
            ->and((bool) $target->is_valid)->toBeFalse();
    });

    it('sincroniza regras do usuário aceitando lista de ids ou de objetos', function () {
        $target = datasusUser(['module_id' => $this->module->id]);
        $this->trackedUserIds[] = $target->id;

        $roleA = datasusRole('datasus-perfil-a');
        $roleB = datasusRole('datasus-perfil-b');
        array_push($this->trackedRoleIds, $roleA->id, $roleB->id);

        datasusRequest(datasusActingAs($this->actor), 'UserController@rolesUser', ['user' => $target], [
            'roles' => [$roleA->id, $roleB->id],
        ])->assertOk()->assertJson(['message' => 'Regras do usuário atualizadas com sucesso.']);

        expect($target->fresh()->roles->pluck('name')->all())
            ->toEqualCanonicalizing(['datasus-perfil-a', 'datasus-perfil-b']);

        datasusRequest(datasusActingAs($this->actor), 'UserController@rolesUser', ['user' => $target], [
            ['id' => $roleB->id],
        ])->assertOk();

        expect($target->fresh()->roles->pluck('name')->all())->toBe(['datasus-perfil-b']);
    });

    it('repassa o erro 400 do UserService', function () {
        $target = datasusUser(['module_id' => $this->module->id]);
        $this->trackedUserIds[] = $target->id;

        $client = datasusActingAs($this->actor);

        $this->partialMock(UserService::class, function ($mock) {
            $mock->shouldReceive('lockUser')
                ->once()
                ->andReturn(response()->json(['message' => 'Erro ao alternar trava'], 400));
        });

        datasusRequest($client, 'UserController@lockUser', ['user' => $target])
            ->assertStatus(400)
            ->assertJson(['message' => 'Erro ao alternar trava']);
    });
});