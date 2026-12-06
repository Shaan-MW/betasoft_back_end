<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminStudentListTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_sees_students_who_joined(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('admin'));

        $student = User::factory()->create([
            'name' => 'Joined Student',
            'user_account_status' => 'active',
        ]);
        $student->assignRole(Role::findOrCreate('student'));

        $response = $this->actingAs($admin)->getJson('/api/admin/students');

        $response->assertOk();
        $response->assertJsonFragment([
            'id' => $student->id,
            'name' => 'Joined Student',
            'email' => $student->email,
            'status' => 'active',
        ]);
        $response->assertJsonMissing(['email' => $admin->email]);
    }

    public function test_student_cannot_list_students(): void
    {
        $student = User::factory()->create();
        $student->assignRole(Role::findOrCreate('student'));

        $this->actingAs($student)->getJson('/api/admin/students')->assertForbidden();
    }
}
