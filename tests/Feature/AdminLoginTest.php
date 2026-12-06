<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_admin_can_sign_in(): void
    {
        $admin = User::factory()->create([
            'user_account_status' => 'active',
        ]);
        $admin->assignRole(Role::findOrCreate('admin'));

        $response = $this->postJson('/login/admin', [
            'email' => $admin->email,
            'password' => 'password',
        ]);

        $response->assertNoContent();
        $this->assertAuthenticatedAs($admin);
    }

    public function test_student_password_does_not_open_admin(): void
    {
        $student = User::factory()->create([
            'user_account_status' => 'active',
        ]);

        $response = $this->postJson('/login/admin', [
            'email' => $student->email,
            'password' => 'password',
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('email');
        $this->assertGuest();
    }

    public function test_blocked_admin_cannot_sign_in(): void
    {
        $admin = User::factory()->create([
            'user_account_status' => 'blocked',
        ]);
        $admin->assignRole(Role::findOrCreate('admin'));

        $this->postJson('/login/admin', [
            'email' => $admin->email,
            'password' => 'password',
        ])->assertUnprocessable();

        $this->assertGuest();
    }
}
