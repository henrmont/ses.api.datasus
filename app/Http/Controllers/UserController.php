<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\UserService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        protected UserService $userService
    ) {}

    /**
     * Retorna o usuário autenticado com seus relacionamentos.
     */
    public function getMe(): JsonResponse
    {
        $me = User::with('roles.permissions', 'professional.types')->find(auth()->id());

        return response()->json($me, JsonResponse::HTTP_OK);
    }

    /**
     * Listar usuários do sistema DataSUS.
     */
    public function getUsers(): JsonResponse
    {
        $this->authorize('datasus/usuário listar');

        $users = User::query()
            ->datasus()
            ->with(['roles', 'professional.types'])
            ->where('email', '!=', 'admin.datasus@ses.mt.gov.br')
            ->latest('id')
            ->get();

        return response()->json($users, JsonResponse::HTTP_OK);
    }

    /**
     * Listar perfis/roles do DataSUS.
     */
    public function getRoles(): JsonResponse
    {
        $this->authorize('datasus/usuário listar');

        $roles = Role::query()
            ->with('permissions')
            ->where('name', 'LIKE', 'datasus%')
            ->get();

        return response()->json($roles, JsonResponse::HTTP_OK);
    }

    /**
     * Criar um novo usuário.
     */
    public function createUser(Request $request): JsonResponse
    {
        $this->authorize('datasus/usuário criar');

        return $this->userService->createUser($request);
    }

    /**
     * Atualizar dados completos de um usuário (PUT).
     */
    public function updateUser(User $user, Request $request): JsonResponse
    {
        $this->authorize('datasus/usuário atualizar');

        return $this->userService->updateUser($user, $request);
    }

    /**
     * Alternar estado de bloqueio/edição do usuário no módulo (PATCH /{user}/lock).
     */
    public function lockUser(User $user): JsonResponse
    {
        $this->authorize('datasus/usuário travar');

        return $this->userService->lockUser($user);
    }

    /**
     * Alternar estado de validação do usuário no módulo (PATCH /{user}/validate).
     */
    public function validateUser(User $user): JsonResponse
    {
        $this->authorize('datasus/usuário validar');

        return $this->userService->validateUser($user);
    }

    /**
     * Excluir um usuário.
     */
    public function deleteUser(User $user): JsonResponse
    {
        $this->authorize('datasus/usuário deletar');

        return $this->userService->deleteUser($user);
    }

    /**
     * Sincronizar as regras/permissões atribuídas ao usuário (PUT /users/{user}/roles).
     */
    public function rolesUser(User $user, Request $request): JsonResponse
    {
        $this->authorize('datasus/usuário atualizar');

        return $this->userService->rolesUser($user, $request);
    }

    /*
    |--------------------------------------------------------------------------
    | Validadores Assíncronos (Existência de Registros)
    |--------------------------------------------------------------------------
    */

    /**
     * Verifica se o e-mail informado já existe no módulo.
     * GET /datasus/users/exists-email/{email}/{currentEmail?}
     */
    public function emailUserExists(string $email, ?string $currentEmail = null): JsonResponse
    {
        $this->authorize('datasus/usuário listar');

        $email = strtolower(trim($email));
        $currentEmail = $currentEmail !== null ? strtolower(trim($currentEmail)) : null;

        $exists = User::query()
            ->datasus()
            ->where('email', $email)
            ->when($currentEmail, fn ($query) => $query->where('email', '!=', $currentEmail))
            ->exists();

        return response()->json($exists, JsonResponse::HTTP_OK);
    }
}