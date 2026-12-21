<?php

/*
|--------------------------------------------------------------------------
| Helpers compartilhados da suíte de testes da api.datasus
|--------------------------------------------------------------------------
|
| As rotas são localizadas pela ação do controller (ex.: "UserController@getUsers"),
| e não pelo nome, para os testes não dependerem da nomenclatura do routes/api.php.
| Os nomes das funções têm o prefixo "datasus" para não colidir com outros arquivos
| carregados pelo Pest no mesmo processo.
|
*/

use App\Models\Module;
use App\Models\Professional;
use App\Models\User;
use App\Models\UserModule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

if (! function_exists('datasusRoute')) {
    function datasusRoute(string $action): RouteDefinition
    {
        foreach (Route::getRoutes() as $route) {
            $actionName = $route->getActionName();

            if ($actionName === $action || str_ends_with($actionName, '\\' . $action)) {
                return $route;
            }
        }

        throw new RuntimeException("Nenhuma rota registrada para {$action}.");
    }

    /**
     * Monta a URL da rota. Parâmetros que não existem na URI viram query string.
     */
    function datasusUrl(string $action, array $parameters = []): string
    {
        $uri = preg_replace_callback('/\{(\w+)\??\}/', function (array $match) use (&$parameters) {
            $value = $parameters[$match[1]] ?? '';
            unset($parameters[$match[1]]);

            return rawurlencode($value instanceof Model ? (string) $value->getRouteKey() : (string) $value);
        }, datasusRoute($action)->uri());

        $uri = '/' . trim(preg_replace('#/+#', '/', $uri), '/');

        return url($uri) . ($parameters !== [] ? '?' . http_build_query($parameters) : '');
    }

    /**
     * Envia a requisição usando o verbo HTTP registrado na rota.
     */
    function datasusRequest($client, string $action, array $parameters = [], array $payload = [])
    {
        $methods = array_values(array_diff(datasusRoute($action)->methods(), ['HEAD']));
        $url = datasusUrl($action, $parameters);

        return match ($methods[0] ?? 'GET') {
            'GET'    => $client->getJson($url),
            'POST'   => $client->postJson($url, $payload),
            'PUT'    => $client->putJson($url, $payload),
            'PATCH'  => $client->patchJson($url, $payload),
            'DELETE' => $client->deleteJson($url, $payload),
        };
    }

    function datasusActingAs(User $user)
    {
        Http::fake([
            '*/api/auth/me' => Http::response([
                'id'        => $user->id,
                'name'      => $user->name,
                'email'     => $user->email,
                'module_id' => $user->module_id,
                'is_valid'  => $user->is_valid,
                'user'      => [
                    'id'        => $user->id,
                    'name'      => $user->name,
                    'email'     => $user->email,
                    'module_id' => $user->module_id,
                    'is_valid'  => $user->is_valid,
                ],
            ], 200),
        ]);

        return test()->withToken('test-jwt-token');
    }

    function datasusFailAuthApi(): void
    {
        Http::fake([
            '*/api/auth/me' => Http::response(['message' => 'Unauthenticated.'], 401),
        ]);
    }

    /**
     * Próximo id livre contando também os registros com soft delete
     * (o Model::max() ignoraria esses e repetiria um id já usado).
     */
    function datasusNextId(string $modelClass): int
    {
        $model = new $modelClass();

        return ((int) $model->getConnection()->table($model->getTable())->max($model->getKeyName())) + 1;
    }

    /**
     * Os testes forçam ids pelo FDW; a sequência do banco auth precisa andar junto,
     * senão um insert do próprio service (ex.: createUser) cai num id já usado.
     */
    function datasusSyncAuthSequence(string $table): void
    {
        DB::connection('auth')->statement(
            "SELECT setval(pg_get_serial_sequence('{$table}', 'id'), GREATEST((SELECT COALESCE(MAX(id), 0) FROM \"{$table}\"), 1))"
        );
    }

    function datasusNextTableId(string $table, string $connection): int
    {
        return ((int) DB::connection($connection)->table($table)->max('id')) + 1;
    }

    function datasusUserModuleConnection(): string
    {
        return (new UserModule())->getConnectionName() ?: config('database.default');
    }

    function datasusHasProfessionalTypes(): bool
    {
        return Schema::hasTable('professional_types');
    }

    function datasusModule(): Module
    {
        return Module::where('name', 'datasus')->first()
            ?? Module::forceCreate([
                'id'          => datasusNextId(Module::class),
                'name'        => 'datasus',
                'description' => 'Módulo DataSUS',
                'url'         => '/datasus',
            ]);
    }

    function datasusUser(array $attributes = []): User
    {
        $user = User::factory()->create(array_merge([
            'id'       => datasusNextId(User::class),
            'is_valid' => true,
        ], $attributes));

        datasusSyncAuthSequence('users');

        return $user;
    }

    function datasusPermission(string $name, string $guardName = 'api'): Permission
    {
        $permission = Permission::where('name', $name)->where('guard_name', $guardName)->first()
            ?? Permission::forceCreate([
                'id'         => datasusNextId(Permission::class),
                'name'       => $name,
                'guard_name' => $guardName,
            ]);

        datasusSyncAuthSequence('permissions');

        return $permission;
    }

    function datasusRole(string $name, string $guardName = 'api'): Role
    {
        $role = Role::where('name', $name)->where('guard_name', $guardName)->first()
            ?? Role::forceCreate([
                'id'         => datasusNextId(Role::class),
                'name'       => $name,
                'guard_name' => $guardName,
            ]);

        datasusSyncAuthSequence('roles');

        return $role;
    }

    function datasusProfessional(array $attributes = []): Professional
    {
        return Professional::create(array_merge([
            'name'         => 'Profissional Teste',
            'phone'        => '65999990000',
            'registration' => 'REG-' . random_int(1000, 9999),
        ], $attributes));
    }

    function datasusLinkUserToModule(User $user, Module $module, array $attributes = []): void
    {
        $values = array_merge(['is_valid' => true, 'is_editable' => true], $attributes);
        $connection = datasusUserModuleConnection();

        $existing = DB::connection($connection)->table('user_modules')
            ->where('user_id', $user->id)
            ->where('module_id', $module->id)
            ->first();

        if ($existing) {
            DB::connection($connection)->table('user_modules')->where('id', $existing->id)->update($values);

            return;
        }

        DB::connection($connection)->table('user_modules')->insert(array_merge([
            'id'        => datasusNextTableId('user_modules', $connection),
            'user_id'   => $user->id,
            'module_id' => $module->id,
        ], $values));

        datasusSyncAuthSequence('user_modules');
    }

    function datasusCleanupUsers(array $userIds): void
    {
        if ($userIds === []) {
            return;
        }

        // Query builder direto: remove também os registros com soft delete.
        $professionalIds = DB::table('professionals')->whereIn('user_id', $userIds)->pluck('id');

        if ($professionalIds->isNotEmpty()) {
            if (datasusHasProfessionalTypes()) {
                DB::table('professional_types')->whereIn('professional_id', $professionalIds)->delete();
            }

            DB::table('professionals')->whereIn('id', $professionalIds)->delete();
        }

        DB::connection(datasusUserModuleConnection())->table('user_modules')->whereIn('user_id', $userIds)->delete();
        DB::connection('auth')->table('user_modules')->whereIn('user_id', $userIds)->delete();
        DB::connection('auth')->table('model_has_roles')->whereIn('model_id', $userIds)->delete();
        DB::connection('auth')->table('model_has_permissions')->whereIn('model_id', $userIds)->delete();
        // Delete definitivo (o model User usa soft delete e deixaria id e e-mail ocupados).
        DB::connection('auth')->table('users')->whereIn('id', $userIds)->delete();
    }

    function datasusCleanupRolesAndPermissions(array $roleIds = [], array $permissionIds = []): void
    {
        if ($roleIds !== []) {
            DB::connection('auth')->table('role_has_permissions')->whereIn('role_id', $roleIds)->delete();
            DB::connection('auth')->table('model_has_roles')->whereIn('role_id', $roleIds)->delete();
            DB::connection('auth')->table('roles')->whereIn('id', $roleIds)->delete();
        }

        if ($permissionIds !== []) {
            DB::connection('auth')->table('role_has_permissions')->whereIn('permission_id', $permissionIds)->delete();
            DB::connection('auth')->table('model_has_permissions')->whereIn('permission_id', $permissionIds)->delete();
            DB::connection('auth')->table('permissions')->whereIn('id', $permissionIds)->delete();
        }
    }
}