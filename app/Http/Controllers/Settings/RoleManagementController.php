<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use App\Services\Security\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RoleManagementController extends Controller
{
    public function index(): Response
    {
        $roles = Role::query()
            ->with('permissions:id,name,display_name,module')
            ->withCount('users')
            ->orderBy('id')
            ->get()
            ->map(fn (Role $role) => [
                'id' => $role->id,
                'name' => $role->name,
                'display_name' => $role->display_name,
                'description' => $role->description,
                'is_system' => $role->is_system,
                'users_count' => $role->users_count,
                'permission_ids' => $role->permissions->pluck('id')->values(),
            ]);

        $permissions = Permission::query()
            ->orderBy('module')
            ->orderBy('name')
            ->get(['id', 'name', 'display_name', 'module', 'description']);

        return Inertia::render('Settings/Roles', [
            'roles' => $roles,
            'permissions' => $permissions,
        ]);
    }

    public function update(Request $request, Role $role, AuditLogger $auditLogger): RedirectResponse
    {
        if ($role->name === 'admin') {
            return back()->with('error', 'The Administrator role retains all system permissions and cannot be restricted.');
        }

        $validated = $request->validate([
            'display_name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'permission_ids' => ['array'],
            'permission_ids.*' => ['integer', 'exists:permissions,id'],
        ]);

        $role->update([
            'display_name' => $validated['display_name'],
            'description' => $validated['description'] ?? null,
        ]);

        $role->permissions()->sync($validated['permission_ids'] ?? []);

        $auditLogger->log(
            action: 'roles.updated',
            module: 'settings',
            summary: "Updated permissions for role {$role->name}.",
            auditable: $role,
            metadata: ['permission_ids' => $validated['permission_ids'] ?? []],
            request: $request,
        );

        return back()->with('success', "Role {$role->display_name} updated.");
    }
}
