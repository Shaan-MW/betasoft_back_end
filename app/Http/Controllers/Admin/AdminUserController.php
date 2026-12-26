<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\AuthorizesAdminPermission;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\SriLankanMobile;
use App\Support\SriLankanPhone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;

class AdminUserController extends Controller
{
    use AuthorizesAdminPermission;

    public function index(Request $request): JsonResponse
    {
        $this->authorizePermission($request, 'users.view');

        $users = User::query()
            ->with('roles:id,name')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (User $user) => $this->payload($user))
            ->values();

        return response()->json($users);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizePermission($request, 'users.create');

        $this->normalizePhone($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'phone' => ['nullable', 'string', new SriLankanMobile, 'unique:users,phone'],
            'status' => ['sometimes', Rule::in(['active', 'blocked'])],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', Rule::exists('roles', 'name')->where('guard_name', 'web')],
        ], [
            'phone.unique' => 'This phone number is already registered.',
        ]);

        $user = User::query()->create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
        ]);

        $user->forceFill([
            'phone' => $data['phone'] ?? null,
            'user_account_status' => $data['status'] ?? 'active',
        ])->save();

        $user->syncRoles($data['roles']);

        return response()->json($this->payload($user->load('roles:id,name')), 201);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $this->authorizePermission($request, 'users.update');

        $this->normalizePhone($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['nullable', 'confirmed', Password::defaults()],
            'phone' => ['nullable', 'string', new SriLankanMobile, Rule::unique('users', 'phone')->ignore($user->id)],
            'status' => ['required', Rule::in(['active', 'blocked'])],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', Rule::exists('roles', 'name')->where('guard_name', 'web')],
        ], [
            'phone.unique' => 'This phone number is already registered.',
        ]);

        $actor = $request->user();
        if ($actor !== null && $actor->id === $user->id) {
            if (($data['status'] ?? null) === 'blocked') {
                abort(422, 'You cannot block your own account.');
            }
            if (! in_array('admin', $data['roles'], true) && $user->hasRole('admin')) {
                abort(422, 'You cannot remove your own admin role.');
            }
        }

        $user->fill([
            'name' => $data['name'],
            'email' => $data['email'],
        ]);

        if (! empty($data['password'])) {
            $user->password = $data['password'];
        }

        $user->save();

        $user->forceFill([
            'phone' => $data['phone'] ?? null,
            'user_account_status' => $data['status'],
        ])->save();

        $user->syncRoles($data['roles']);

        return response()->json($this->payload($user->load('roles:id,name')));
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        $this->authorizePermission($request, 'users.delete');

        if ($request->user()?->id === $user->id) {
            abort(422, 'You cannot delete your own account.');
        }

        if ($user->hasRole('admin')) {
            $adminRole = Role::findByName('admin', 'web');
            if ($adminRole->users()->count() <= 1) {
                abort(422, 'Cannot delete the last admin user.');
            }
        }

        $user->delete();

        return response()->json(null, 204);
    }

    /** Store phone numbers in one canonical form so duplicates are caught. */
    private function normalizePhone(Request $request): void
    {
        $phone = $request->input('phone');

        if (is_string($phone) && trim($phone) !== '') {
            $request->merge(['phone' => SriLankanPhone::normalize($phone) ?? trim($phone)]);
        }
    }

    /**
     * @return array{id: int, name: string, email: string, phone: string|null, status: string, roles: list<string>, created_at: mixed}
     */
    private function payload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'status' => $user->user_account_status ?? 'active',
            'roles' => $user->getRoleNames()->values()->all(),
            'created_at' => $user->created_at,
        ];
    }
}
