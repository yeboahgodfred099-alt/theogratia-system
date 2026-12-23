<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class RbacSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            ['name' => 'dashboard.view', 'display_name' => 'View Main Dashboard', 'module' => 'dashboard'],

            ['name' => 'leads.view', 'display_name' => 'View Lead & Enquiry Channels', 'module' => 'lead_automation'],
            ['name' => 'leads.reply', 'display_name' => 'Send Manual Channel Replies', 'module' => 'lead_automation'],
            ['name' => 'leads.manage', 'display_name' => 'Manage Contacts & Retry Jobs', 'module' => 'lead_automation'],

            ['name' => 'project_intake.view', 'display_name' => 'View Project Intake & Approvals', 'module' => 'project_intake'],
            ['name' => 'project_intake.create', 'display_name' => 'Create Approved Projects', 'module' => 'project_intake'],
            ['name' => 'project_intake.approve', 'display_name' => 'Approve Projects Internally', 'module' => 'project_intake'],
            ['name' => 'project_intake.manage', 'display_name' => 'Review Enquiries & Manage Project Intake', 'module' => 'project_intake'],

            ['name' => 'creative_brief.view', 'display_name' => 'View Creative Briefs', 'module' => 'creative_brief'],
            ['name' => 'creative_brief.manage_templates', 'display_name' => 'Manage Creative Brief Templates', 'module' => 'creative_brief'],
            ['name' => 'creative_brief.create', 'display_name' => 'Create & Complete Creative Briefs', 'module' => 'creative_brief'],
            ['name' => 'creative_brief.manage', 'display_name' => 'Manage Briefs & Assets', 'module' => 'creative_brief'],
            ['name' => 'creative_brief.approve', 'display_name' => 'Approve Creative Briefs for Production', 'module' => 'creative_brief'],

            ['name' => 'ai.view', 'display_name' => 'View AI Settings & Agents', 'module' => 'ai_management'],
            ['name' => 'ai.manage', 'display_name' => 'Configure Global AI & Channel Agents', 'module' => 'ai_management'],

            ['name' => 'integrations.view', 'display_name' => 'View Integration Statuses', 'module' => 'integrations'],
            ['name' => 'integrations.manage', 'display_name' => 'Configure & Test Integrations', 'module' => 'integrations'],

            ['name' => 'users.manage', 'display_name' => 'Manage Users', 'module' => 'settings'],
            ['name' => 'roles.manage', 'display_name' => 'Manage Roles & Permissions', 'module' => 'settings'],
            ['name' => 'monitoring.view', 'display_name' => 'View System Logs & Queue Health', 'module' => 'settings'],
            ['name' => 'settings.manage', 'display_name' => 'Manage General Settings', 'module' => 'settings'],
        ];

        $permissionMap = [];
        foreach ($permissions as $item) {
            $permission = Permission::query()->updateOrCreate(
                ['name' => $item['name']],
                [
                    'display_name' => $item['display_name'],
                    'module' => $item['module'],
                ]
            );
            $permissionMap[$permission->name] = $permission->id;
        }

        $rolesDefinition = [
            'admin' => [
                'display_name' => 'Administrator',
                'description' => 'Full unrestricted platform access across all modules, integrations, AI agents, and security settings.',
                'is_system' => true,
                'permissions' => array_keys($permissionMap),
            ],
            'operations_manager' => [
                'display_name' => 'Operations Manager',
                'description' => 'Manages automations, AI agents, integrations, project intake, and monitoring.',
                'is_system' => true,
                'permissions' => [
                    'dashboard.view',
                    'leads.view', 'leads.reply', 'leads.manage',
                    'project_intake.view', 'project_intake.create', 'project_intake.approve', 'project_intake.manage',
                    'creative_brief.view', 'creative_brief.manage_templates', 'creative_brief.create', 'creative_brief.manage',
                    'ai.view', 'ai.manage',
                    'integrations.view', 'integrations.manage',
                    'monitoring.view',
                ],
            ],
            'support_agent' => [
                'display_name' => 'Support Agent',
                'description' => 'Handles customer conversations across channels and assists with brief preparation.',
                'is_system' => true,
                'permissions' => [
                    'dashboard.view',
                    'leads.view', 'leads.reply',
                    'project_intake.view',
                    'creative_brief.view', 'creative_brief.create',
                ],
            ],
            'creative_lead' => [
                'display_name' => 'Creative Lead',
                'description' => 'Defines creative brief templates, reviews completed briefs, requests changes, and approves for production.',
                'is_system' => true,
                'permissions' => [
                    'dashboard.view',
                    'project_intake.view',
                    'creative_brief.view', 'creative_brief.manage_templates', 'creative_brief.create', 'creative_brief.manage', 'creative_brief.approve',
                ],
            ],
            'viewer' => [
                'display_name' => 'Viewer',
                'description' => 'Read-only access to dashboards, conversations, projects, and creative briefs.',
                'is_system' => true,
                'permissions' => [
                    'dashboard.view',
                    'leads.view',
                    'project_intake.view',
                    'creative_brief.view',
                    'ai.view',
                    'integrations.view',
                ],
            ],
        ];

        $adminRole = null;
        foreach ($rolesDefinition as $name => $config) {
            $role = Role::query()->updateOrCreate(
                ['name' => $name],
                [
                    'display_name' => $config['display_name'],
                    'description' => $config['description'],
                    'is_system' => $config['is_system'],
                ]
            );

            $ids = collect($config['permissions'])
                ->map(fn (string $perm) => $permissionMap[$perm] ?? null)
                ->filter()
                ->values()
                ->all();

            $role->permissions()->sync($ids);

            if ($name === 'admin') {
                $adminRole = $role;
            }
        }

        $adminUser = User::query()->firstOrCreate(
            ['email' => 'admin@theogratia.local'],
            [
                'name' => 'System Administrator',
                'password' => Hash::make('Password123!'),
                'email_verified_at' => now(),
                'is_active' => true,
            ]
        );

        if ($adminRole && ! $adminUser->roles()->where('roles.id', $adminRole->id)->exists()) {
            $adminUser->roles()->attach($adminRole->id);
        }
    }
}
