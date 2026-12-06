<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CustomerLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_student_can_sign_in(): void
    {
        $student = User::factory()->create([
            'user_account_status' => 'active',
        ]);
        $student->assignRole(Role::findOrCreate('student'));

        $response = $this->postJson('/login', [
            'email' => $student->email,
            'password' => 'password',
        ]);

        $response->assertNoContent();
        $this->assertAuthenticatedAs($student);
    }

    public function test_admin_password_does_not_open_the_customer_login(): void
    {
        $admin = User::factory()->create([
            'user_account_status' => 'active',
        ]);
        $admin->assignRole(Role::findOrCreate('admin'));

        $this->postJson('/login', [
            'email' => $admin->email,
            'password' => 'password',
        ])->assertUnprocessable();

        $this->assertGuest();
    }

    public function test_blocked_student_cannot_sign_in(): void
    {
        $student = User::factory()->create([
            'user_account_status' => 'blocked',
        ]);
        $student->assignRole(Role::findOrCreate('student'));

        $this->postJson('/login', [
            'email' => $student->email,
            'password' => 'password',
        ])->assertUnprocessable();

        $this->assertGuest();
    }
}
