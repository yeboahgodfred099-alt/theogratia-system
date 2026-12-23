<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

class GeneralSettingsController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Settings/General', [
            'environment' => [
                'appName' => config('app.name'),
                'appEnv' => config('app.env'),
                'databaseConnection' => config('database.default'),
                'queueConnection' => config('queue.default'),
                'broadcastConnection' => config('broadcasting.default'),
                'filesystemDisk' => config('filesystems.default'),
                'reverbHost' => config('reverb.apps.apps.0.options.host'),
                'reverbPort' => config('reverb.apps.apps.0.options.port'),
                'reverbScheme' => config('reverb.apps.apps.0.options.scheme'),
            ],
        ]);
    }
}
