<?php

namespace App\Http\Controllers\Admin\Concerns;

use Illuminate\Http\Request;

trait AuthorizesAdminPermission
{
    private function authorizePermission(Request $request, string $permission): void
    {
        $user = $request->user();

        if ($user === null || ! $user->can($permission)) {
            abort(403);
        }
    }
}
