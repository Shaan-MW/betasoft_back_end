<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\AuthorizesAdminPermission;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    use AuthorizesAdminPermission;

    /** @var list<string> */
    private const PROTECTED_ROLES = ['admin', 'student'];

    public function index(Request $request): JsonResponse
    {
        $this->authorizePermission($request, 'roles.view');

        $roles = Role::query()
            ->where('guard_name', 'web')
            ->orderBy('name')
            ->with('permissions')
            ->get()
            ->map(fn (Role $role) => $this->payload($role))
            ->values();

        return response()->json($roles);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizePermission($request, 'roles.create');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:125', 'alpha_dash', Rule::unique('roles', 'name')->where('guard_name', 'web')],
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => ['string', Rule::exists('permissions', 'name')->where('guard_name', 'web')],
        ]);

        $role = Role::create([
            'name' => strtolower($data['name']),
            'guard_name' => 'web',
        ]);

        if (! empty($data['permissions'])) {
            $role->syncPermissions($data['permissions']);
        }

        return response()->json($this->payload($role->load('permissions')), 201);
    }

    public function update(Request $request, Role $role): JsonResponse
    {
        $this->authorizePermission($request, 'roles.update');
        $this->ensureWebGuard($role);

        $data = $request->validate([
            'name' => [
                'required',
                'string',
                'max:125',
                'alpha_dash',
                Rule::unique('roles', 'name')->where('guard_name', 'web')->ignore($role->id),
            ],
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => ['string', Rule::exists('permissions', 'name')->where('guard_name', 'web')],
        ]);

        if (in_array($role->name, self::PROTECTED_ROLES, true) && strtolower($data['name']) !== $role->name) {
            abort(422, 'System roles cannot be renamed.');
        }

        $role->name = strtolower($data['name']);
        $role->save();

        if (array_key_exists('permissions', $data)) {
            $this->authorizePermission($request, 'permissions.assign');
            $role->syncPermissions($data['permissions'] ?? []);
        }

        return response()->json($this->payload($role->load('permissions')));
    }

    public function destroy(Request $request, Role $role): JsonResponse
    {
        $this->authorizePermission($request, 'roles.delete');
        $this->ensureWebGuard($role);

        if (in_array($role->name, self::PROTECTED_ROLES, true)) {
            abort(422, 'System roles cannot be deleted.');
        }

        $role->delete();

        return response()->json(null, 204);
    }

    public function syncPermissions(Request $request, Role $role): JsonResponse
    {
        $this->authorizePermission($request, 'permissions.assign');
        $this->ensureWebGuard($role);

        $data = $request->validate([
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', Rule::exists('permissions', 'name')->where('guard_name', 'web')],
        ]);

        $role->syncPermissions($data['permissions']);

        return response()->json($this->payload($role->load('permissions')));
    }

    /**
     * @return array{id: int, name: string, protected: bool, permissions: list<string>, users_count: int}
     */
    private function payload(Role $role): array
    {
        return [
            'id' => $role->id,
            'name' => $role->name,
            'protected' => in_array($role->name, self::PROTECTED_ROLES, true),
            'permissions' => $role->permissions->pluck('name')->values()->all(),
            'users_count' => $role->users()->count(),
        ];
    }

    private function ensureWebGuard(Role $role): void
    {
        if ($role->guard_name !== 'web') {
            abort(404);
        }
    }
}
