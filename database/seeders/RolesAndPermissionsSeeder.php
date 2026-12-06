<?php

namespace Database\Seeders;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * Create every permission and the three built-in roles. Permissions are only
     * given to a role when it is first created, so changes made by an admin
     * survive a re-run.
     */
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (PermissionName::cases() as $permission) {
            Permission::findOrCreate($permission->value);
        }

        Permission::query()->where('name', 'tickets.assign')->where('guard_name', 'web')->delete();

        // DatabaseSeeder disables model events, which Spatie normally uses to clear this cache.
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->renameLegacyRoles();

        foreach (RoleName::cases() as $roleName) {
            $role = Role::findOrCreate($roleName->value);

            if ($role->wasRecentlyCreated) {
                $role->givePermissionTo(array_map(
                    fn (PermissionName $permission): string => $permission->value,
                    $roleName->defaultPermissions(),
                ));
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    protected function renameLegacyRoles(): void
    {
        foreach ([
            'employee' => RoleName::Customer,
            'support' => RoleName::ProjectLeader,
        ] as $legacyName => $roleName) {
            $legacyRole = Role::query()->where('name', $legacyName)->where('guard_name', 'web')->first();

            if (! $legacyRole) {
                continue;
            }

            $role = Role::query()->where('name', $roleName->value)->where('guard_name', 'web')->first();

            if (! $role) {
                $legacyRole->update(['name' => $roleName->value]);

                continue;
            }

            DB::transaction(function () use ($legacyRole, $role): void {
                $assignments = DB::table('model_has_roles')
                    ->where('role_id', $legacyRole->id)
                    ->get(['model_id', 'model_type'])
                    ->map(fn (object $assignment): array => [
                        'role_id' => $role->id,
                        'model_id' => $assignment->model_id,
                        'model_type' => $assignment->model_type,
                    ])
                    ->all();

                if ($assignments !== []) {
                    DB::table('model_has_roles')->insertOrIgnore($assignments);
                }

                $permissions = DB::table('role_has_permissions')
                    ->where('role_id', $legacyRole->id)
                    ->get(['permission_id'])
                    ->map(fn (object $permission): array => [
                        'role_id' => $role->id,
                        'permission_id' => $permission->permission_id,
                    ])
                    ->all();

                if ($permissions !== []) {
                    DB::table('role_has_permissions')->insertOrIgnore($permissions);
                }

                $legacyRole->delete();
            });
        }
    }
}
