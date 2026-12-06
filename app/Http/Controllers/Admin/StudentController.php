<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StudentController extends Controller
{
    /**
     * Students who joined through the public site.
     */
    public function index(Request $request): JsonResponse
    {
        $admin = $request->user();

        if ($admin === null || ! $admin->hasRole('admin')) {
            abort(403);
        }

        $students = User::role('student')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (User $student) => [
                'id' => $student->id,
                'name' => $student->name,
                'email' => $student->email,
                'phone' => $student->phone,
                'status' => $student->user_account_status,
                'joined_at' => $student->created_at,
            ])
            ->values();

        return response()->json($students);
    }
}
