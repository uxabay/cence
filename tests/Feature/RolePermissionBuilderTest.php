<?php

namespace Tests\Feature;

use App\Filament\Resources\Roles\RoleResource;
use App\Models\User;
use BezhanSalleh\FilamentShield\Facades\FilamentShield;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RolePermissionBuilderTest extends TestCase
{
    use RefreshDatabase;

    public function test_role_edit_page_renders_custom_permission_fields(): void
    {
        $this->withoutVite();

        Gate::before(fn (): bool => true);

        $role = Role::query()->create([
            'name' => 'reviewer',
            'guard_name' => 'web',
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('filament.admin.resources.shield.roles.edit', ['record' => $role->getKey()]))
            ->assertOk();

        $permissions = FilamentShield::getDefaultPermissionKeys(RoleResource::class, ['viewAny', 'update']);

        $this->assertSame(['view_any_role', 'update_role'], array_column($permissions, 'key'));
        $this->assertArrayHasKey('manage_roles', FilamentShield::getCustomPermissions());
    }
}
