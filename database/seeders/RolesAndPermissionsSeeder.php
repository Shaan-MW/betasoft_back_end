<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * Application permissions and role assignments.
     */
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permissions = [
            'grades.view',
            'grades.create',
            'grades.update',
            'grades.delete',
            'chapters.view',
            'chapters.create',
            'chapters.update',
            'chapters.delete',
            'sub_chapters.view',
            'sub_chapters.create',
            'sub_chapters.update',
            'sub_chapters.delete',
            'sub_chapter_videos.view',
            'sub_chapter_videos.create',
            'sub_chapter_videos.update',
            'sub_chapter_videos.delete',
            'roles.view',
            'roles.create',
            'roles.update',
            'roles.delete',
            'users.view',
            'users.create',
            'users.update',
            'users.delete',
            'permissions.view',
            'permissions.assign',
            'payments.view',
            'payments.confirm',
            'video_comments.view',
            'video_comments.moderate',
            'reviews.view',
            'reviews.moderate',
        ];

        foreach ($permissions as $name) {
            Permission::findOrCreate($name, 'web');
        }

        $admin = Role::findOrCreate('admin', 'web');
        $admin->syncPermissions($permissions);

        Role::findOrCreate('student', 'web');
    }
}
