<?php

require_once __DIR__ . '/../Support/DatasusTestHelpers.php';

use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

function datasusRoleTestPatterns(): array
{
    return [
        'datasus/Auditor %',
        'datasus/antiga-%',
        'datasus/Nova Regra %',
        'datasus/para-excluir-%',
        'datasus/perfil-restrito',
        'datasus/validacao',
        'datasus/regulador',
        'tfd/regra-externa',
        'core/admin-teste',
    ];
}

function datasusCleanupRoleTestArtifacts(array $roleIds): void
{
    $patternIds = Role::query()
        ->where(function ($query) {
            foreach (datasusRoleTestPatterns() as $pattern) {
                str_contains($pattern, '%')
                    ? $query->orWhere('name', 'like', $pattern)
                    : $query->orWhere('name', $pattern);
            }
        })
        ->pluck('id')
        ->all();

    datasusCleanupRolesAndPermissions(array_values(array_unique(array_merge($roleIds, $patternIds))));
}

describe('Rotas de regras (roles) da api.datasus', function () {
    beforeEach(function () {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->trackedUserIds = [];
        $this->trackedRoleIds = [];
        $this->trackedPermissionIds = [];

        $this->module = datasusModule();

        $this->permissions = [
            'list'     => datasusPermission('datasus/regra listar'),
            'create'   => datasusPermission('datasus/regra criar'),
            'update'   => datasusPermission('datasus/regra atualizar'),
            'delete'   => datasusPermission('datasus/regra deletar'),
            'back'     => datasusPermission('datasus/voltar'),
            'download' => datasusPermission('datasus/download'),
            'custom'   => datasusPermission('datasus/sigtap listar'),
        ];

        $this->actor = datasusUser(['module_id' => $this->module->id]);
        $this->trackedUserIds[] = $this->actor->id;
        $this->actor->givePermissionTo(array_map(fn ($p) => $p->name, $this->permissions));
    });

    afterEach(function () {
        datasusCleanupRoleTestArtifacts($this->trackedRoleIds);
        datasusCleanupRolesAndPermissions([], $this->trackedPermissionIds);
        datasusCleanupUsers($this->trackedUserIds);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    });

    it('bloqueia acesso com 400 quando /api/auth/me falha', function () {
        datasusFailAuthApi();

        datasusRequest($this->withToken('invalid-token'), 'RoleController@getRoles')
            ->assertStatus(400)
            ->assertJson(['error' => 'API request failed']);
    });

    it('bloqueia acesso com 403 quando o usuário não tem permissão', function () {
        $restricted = datasusUser();
        $this->trackedUserIds[] = $restricted->id;
        $role = datasusRole('datasus/perfil-restrito');
        $this->trackedRoleIds[] = $role->id;

        datasusRequest(datasusActingAs($restricted), 'RoleController@getRoles')->assertForbidden();
        datasusRequest(datasusActingAs($restricted), 'RoleController@getPermissions')->assertForbidden();
        datasusRequest(datasusActingAs($restricted), 'RoleController@createRole')->assertForbidden();
        datasusRequest(datasusActingAs($restricted), 'RoleController@updateRole', ['role' => $role])->assertForbidden();
        datasusRequest(datasusActingAs($restricted), 'RoleController@deleteRole', ['role' => $role])->assertForbidden();
    });

    it('lista apenas regras e permissões com prefixo datasus/', function () {
        $datasusRole = datasusRole('datasus/regulador');
        $foreignRole = datasusRole('core/admin-teste');
        $foreignPermission = datasusPermission('core/usuário listar teste');
        array_push($this->trackedRoleIds, $datasusRole->id, $foreignRole->id);
        $this->trackedPermissionIds[] = $foreignPermission->id;

        $datasusRole->givePermissionTo($this->permissions['custom']);

        $roleNames = collect(
            datasusRequest(datasusActingAs($this->actor), 'RoleController@getRoles')->assertOk()->json()
        )->pluck('name');

        expect($roleNames)->toContain('datasus/regulador')->not->toContain('core/admin-teste');

        $permissionNames = collect(
            datasusRequest(datasusActingAs($this->actor), 'RoleController@getPermissions')->assertOk()->json()
        )->pluck('name');

        expect($permissionNames)
            ->toContain('datasus/sigtap listar', 'datasus/voltar', 'datasus/download')
            ->not->toContain('core/usuário listar teste');
    });

    it('valida o payload ao criar e atualizar regra', function () {
        $role = datasusRole('datasus/validacao');
        $this->trackedRoleIds[] = $role->id;

        datasusRequest(datasusActingAs($this->actor), 'RoleController@createRole', [], [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);

        datasusRequest(datasusActingAs($this->actor), 'RoleController@createRole', [], [
            'name'        => 'Regra Inválida',
            'permissions' => ['nao-inteiro'],
        ])->assertUnprocessable()->assertJsonValidationErrors(['permissions.0']);

        datasusRequest(datasusActingAs($this->actor), 'RoleController@updateRole', ['role' => $role], [
            'permissions' => [$this->permissions['custom']->id],
        ])->assertUnprocessable()->assertJsonValidationErrors(['name']);
    });

    it('cria regra com prefixo datasus/ e mescla permissões padrão, ignorando as de outros módulos', function () {
        $foreignPermission = datasusPermission('tfd/permissao-externa-teste');
        $this->trackedPermissionIds[] = $foreignPermission->id;
        $suffix = uniqid();

        // O prefixo digitado em caixa alta não pode duplicar: vira "datasus/Auditor ...".
        datasusRequest(datasusActingAs($this->actor), 'RoleController@createRole', [], [
            'name'        => 'DATASUS/Auditor ' . $suffix,
            'permissions' => [$this->permissions['custom']->id, $foreignPermission->id],
        ])->assertCreated()->assertJson(['message' => 'Regra criada com sucesso.']);

        $created = Role::where('name', 'datasus/Auditor ' . $suffix)->first();
        expect($created)->not->toBeNull();
        $this->trackedRoleIds[] = $created->id;

        expect($created->load('permissions')->permissions->pluck('name')->all())
            ->toContain('datasus/sigtap listar', 'datasus/voltar', 'datasus/download')
            ->not->toContain('tfd/permissao-externa-teste');
    });

    it('atualiza nome e sincroniza permissões de uma regra do módulo', function () {
        $suffix = uniqid();
        $role = datasusRole('datasus/antiga-' . $suffix);
        $this->trackedRoleIds[] = $role->id;
        $role->givePermissionTo([$this->permissions['custom'], $this->permissions['back']]);

        datasusRequest(datasusActingAs($this->actor), 'RoleController@updateRole', ['role' => $role], [
            'name'        => 'Nova Regra ' . $suffix,
            'permissions' => [$this->permissions['list']->id],
        ])->assertOk()->assertJson(['message' => 'Regra atualizada com sucesso.']);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $updated = Role::find($role->id)?->load('permissions');

        expect($updated->name)->toBe('datasus/Nova Regra ' . $suffix);
        expect($updated->permissions->pluck('name')->all())
            ->toContain('datasus/regra listar', 'datasus/voltar', 'datasus/download')
            ->not->toContain('datasus/sigtap listar');
    });

    it('exclui regra do módulo', function () {
        $role = datasusRole('datasus/para-excluir-' . uniqid());
        $this->trackedRoleIds[] = $role->id;

        datasusRequest(datasusActingAs($this->actor), 'RoleController@deleteRole', ['role' => $role])
            ->assertOk()
            ->assertJson(['message' => 'Regra deletada com sucesso.']);

        expect(Role::where('id', $role->id)->exists())->toBeFalse();
    });

    it('impede atualizar ou excluir regra de outro módulo', function () {
        $foreignRole = datasusRole('tfd/regra-externa');
        $this->trackedRoleIds[] = $foreignRole->id;

        datasusRequest(datasusActingAs($this->actor), 'RoleController@updateRole', ['role' => $foreignRole], [
            'name'        => 'Tentativa',
            'permissions' => [],
        ])->assertStatus(500);

        datasusRequest(datasusActingAs($this->actor), 'RoleController@deleteRole', ['role' => $foreignRole])
            ->assertStatus(500);

        expect(Role::where('id', $foreignRole->id)->where('name', 'tfd/regra-externa')->exists())->toBeTrue();
    });
});
