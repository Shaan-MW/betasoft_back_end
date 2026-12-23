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

        $this->seedAdmin(env('ADMIN_EMAIL', 'admin@betasoft.lk'), env('ADMIN_PASSWORD'));
    }

    private function seedAdmin(mixed $email, mixed $password): void
    {
        if (! is_string($email) || $email === '' || ! is_string($password) || $password === '') {
            $this->command?->warn('ADMIN_EMAIL or ADMIN_PASSWORD is not set; skipped the admin account.');

            return;
        }

        $user = User::query()->updateOrCreate(
            ['email' => $email],
            [
                'name' => 'Betasoft Admin',
                'password' => $password,
            ],
        );

        $user->forceFill([
            'user_account_status' => 'active',
        ])->save();

        Role::findOrCreate('admin', 'web');
        $user->syncRoles(['admin']);
    }
}
