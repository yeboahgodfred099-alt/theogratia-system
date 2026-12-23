<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function (User $user, $id): bool {
    return (string) $user->id === (string) $id;
});

Broadcast::channel('system.monitoring', function (User $user): bool {
    return $user->hasPermission('monitoring.view') || $user->hasPermission('dashboard.view');
});

Broadcast::channel('system.integrations', function (User $user): bool {
    return $user->hasPermission('integrations.view');
});

Broadcast::channel('channel.whatsapp', function (User $user): bool {
    return $user->hasPermission('leads.view');
});

Broadcast::channel('channel.telegram', function (User $user): bool {
    return $user->hasPermission('leads.view');
});

Broadcast::channel('channel.facebook', function (User $user): bool {
    return $user->hasPermission('leads.view');
});

Broadcast::channel('channel.instagram', function (User $user): bool {
    return $user->hasPermission('leads.view');
});

Broadcast::channel('channel.email', function (User $user): bool {
    return $user->hasPermission('leads.view');
});

Broadcast::channel('module.project-intake', function (User $user): bool {
    return $user->hasPermission('project_intake.view');
});

Broadcast::channel('module.creative-brief', function (User $user): bool {
    return $user->hasPermission('creative_brief.view');
});
