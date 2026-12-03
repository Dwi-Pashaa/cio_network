<?php

use App\Models\Organization;
use App\Models\OrganizationPermission;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permName = 'kirim stock router';

        $permission = Permission::firstOrCreate([
            'name' => $permName,
            'guard_name' => 'web',
        ]);

        // Daftarkan permission ke semua organisasi yang sudah ada
        $organizations = Organization::all();
        foreach ($organizations as $org) {
            OrganizationPermission::firstOrCreate([
                'organization_id' => $org->id,
                'permission_id'   => $permission->id,
            ]);
        }

        // Berikan permission ke role Admin di setiap organisasi
        $adminRoles = Role::where('name', 'Admin')->get();
        foreach ($adminRoles as $adminRole) {
            if (!$adminRole->hasPermissionTo($permName)) {
                $adminRole->givePermissionTo($permission);
            }
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permission = Permission::where('name', 'kirim stock router')
            ->where('guard_name', 'web')
            ->first();

        if ($permission) {
            OrganizationPermission::where('permission_id', $permission->id)->delete();
            $permission->delete();
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
