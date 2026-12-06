<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(RolesAndPermissionsSeeder::class);

        $this->seedAccount(
            env('ADMIN_EMAIL', 'admin@betasoft.lk'),
            env('ADMIN_PASSWORD'),
            'Betasoft Admin',
            'admin',
        );

        $this->seedAccount(
            env('STUDENT_EMAIL', 'student@betasoft.lk'),
            env('STUDENT_PASSWORD'),
            'Betasoft Student',
            'student',
        );

        $this->call(ShowcaseDemoSeeder::class);
    }

    private function seedAccount(mixed $email, mixed $password, string $name, string $role): void
    {
        if (! is_string($email) || $email === '' || ! is_string($password) || $password === '') {
            return;
        }

        $user = User::query()->updateOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => $password,
            ],
        );

        $user->forceFill([
            'user_account_status' => 'active',
        ])->save();

        Role::findOrCreate($role, 'web');
        $user->syncRoles([$role]);
    }
}
