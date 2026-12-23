<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ModulePlaceholderController extends Controller
{
    public function show(Request $request, string $title, string $module, string $phase, string $description): Response
    {
        return Inertia::render('Shared/ModuleScaffold', [
            'title' => $title,
            'module' => $module,
            'phase' => $phase,
            'description' => $description,
            'path' => $request->path(),
        ]);
    }
}
