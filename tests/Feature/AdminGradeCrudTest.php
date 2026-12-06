<?php

namespace Tests\Feature;

use App\Models\Grade;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminGradeCrudTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_admin_can_list_create_update_and_delete_grades(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin)->getJson('/api/admin/grades')
            ->assertOk()
            ->assertExactJson([]);

        $create = $this->actingAs($admin)->postJson('/api/admin/grades', [
            'title' => 'Grade 10',
            'description' => 'Ordinary Level',
        ]);

        $create->assertCreated();
        $create->assertJsonFragment([
            'title' => 'Grade 10',
            'slug' => 'grade-10',
            'description' => 'Ordinary Level',
        ]);

        $gradeId = $create->json('id');

        $this->actingAs($admin)->putJson("/api/admin/grades/{$gradeId}", [
            'title' => 'Grade 11',
            'slug' => 'grade-11',
            'description' => 'Updated',
        ])
            ->assertOk()
            ->assertJsonFragment([
                'title' => 'Grade 11',
                'slug' => 'grade-11',
                'description' => 'Updated',
            ]);

        $this->actingAs($admin)->deleteJson("/api/admin/grades/{$gradeId}")
            ->assertNoContent();

        $this->assertDatabaseMissing('grades', ['id' => $gradeId]);
    }

    public function test_student_without_permissions_cannot_manage_grades(): void
    {
        $student = User::factory()->create();
        $student->assignRole(Role::findOrCreate('student', 'web'));

        Grade::query()->create([
            'title' => 'Grade 10',
            'slug' => 'grade-10',
            'description' => null,
        ]);

        $this->actingAs($student)->getJson('/api/admin/grades')->assertForbidden();
        $this->actingAs($student)->postJson('/api/admin/grades', [
            'title' => 'Grade 11',
        ])->assertForbidden();
    }

    public function test_grade_title_is_required(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin)->postJson('/api/admin/grades', [
            'title' => '',
        ])->assertStatus(422);
    }
}
