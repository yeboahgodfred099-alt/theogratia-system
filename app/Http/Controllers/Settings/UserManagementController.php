<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use App\Services\Security\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class UserManagementController extends Controller
{
    public function index(): Response
    {
        $users = User::query()
            ->with('roles:id,name,display_name')
            ->orderBy('name')
            ->get()
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'is_active' => $user->is_active,
                'last_login_at' => $user->last_login_at?->toIso8601String(),
                'roles' => $user->roles->map(fn (Role $r) => [
                    'id' => $r->id,
                    'name' => $r->name,
                    'display_name' => $r->display_name,
                ])->values(),
            ]);

        $roles = Role::query()->orderBy('display_name')->get(['id', 'name', 'display_name', 'description']);

        return Inertia::render('Settings/Users', [
            'users' => $users,
            'roles' => $roles,
        ]);
    }

    public function store(Request $request, AuditLogger $auditLogger): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', Password::min(8)],
            'role_ids' => ['required', 'array', 'min:1'],
            'role_ids.*' => ['integer', 'exists:roles,id'],
            'is_active' => ['boolean'],
        ]);

        $user = User::query()->create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'is_active' => $validated['is_active'] ?? true,
            'email_verified_at' => now(),
        ]);

        $user->roles()->sync($validated['role_ids']);

        $auditLogger->log(
            action: 'users.created',
            module: 'settings',
            summary: "Created user {$user->email}.",
            auditable: $user,
            metadata: ['role_ids' => $validated['role_ids'], 'is_active' => $user->is_active],
            request: $request,
        );

        return back()->with('success', "User {$user->name} created.");
    }

    public function update(Request $request, User $user, AuditLogger $auditLogger): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['nullable', 'string', Password::min(8)],
            'role_ids' => ['required', 'array', 'min:1'],
            'role_ids.*' => ['integer', 'exists:roles,id'],
            'is_active' => ['boolean'],
        ]);

        if ($user->id === $request->user()->id && ($validated['is_active'] ?? true) === false) {
            return back()->with('error', 'You cannot deactivate your own active account.');
        }

        $attributes = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'is_active' => $validated['is_active'] ?? $user->is_active,
        ];

        if (! empty($validated['password'])) {
            $attributes['password'] = Hash::make($validated['password']);
        }

        $user->update($attributes);
        $user->roles()->sync($validated['role_ids']);

        $auditLogger->log(
            action: 'users.updated',
            module: 'settings',
            summary: "Updated user {$user->email}.",
            auditable: $user,
            metadata: ['role_ids' => $validated['role_ids'], 'is_active' => $user->is_active],
            request: $request,
        );

        return back()->with('success', "User {$user->name} updated.");
    }
}
