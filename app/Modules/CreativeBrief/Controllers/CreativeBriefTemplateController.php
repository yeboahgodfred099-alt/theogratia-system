<?php

namespace App\Modules\CreativeBrief\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CreativeBrief\Models\CreativeBriefAsset;
use App\Modules\CreativeBrief\Models\CreativeBriefTemplate;
use App\Modules\CreativeBrief\Models\CreativeBriefTemplateAsset;
use App\Modules\CreativeBrief\Models\CreativeBriefTemplateField;
use App\Services\Security\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CreativeBriefTemplateController extends Controller
{
    public function index(): Response
    {
        $templates = CreativeBriefTemplate::query()
            ->with(['fields', 'requiredAssets'])
            ->withCount('briefs')
            ->orderBy('name')
            ->get()
            ->map(fn (CreativeBriefTemplate $t) => [
                'id' => $t->id,
                'name' => $t->name,
                'slug' => $t->slug,
                'service_type' => $t->service_type,
                'description' => $t->description,
                'is_active' => $t->is_active,
                'briefs_count' => $t->briefs_count,
                'fields' => $t->fields->map(fn (CreativeBriefTemplateField $f) => [
                    'id' => $f->id,
                    'section' => $f->section,
                    'field_key' => $f->field_key,
                    'label' => $f->label,
                    'field_type' => $f->field_type,
                    'options' => $f->options,
                    'is_required' => $f->is_required,
                ]),
                'required_assets' => $t->requiredAssets->map(fn (CreativeBriefTemplateAsset $a) => [
                    'id' => $a->id,
                    'asset_key' => $a->asset_key,
                    'label' => $a->label,
                    'asset_category' => $a->asset_category,
                    'is_required' => $a->is_required,
                    'description' => $a->description,
                ]),
            ]);

        return Inertia::render('CreativeBrief/Templates', [
            'templates' => $templates,
            'sections' => CreativeBriefTemplateField::SECTIONS,
            'assetCategories' => CreativeBriefAsset::CATEGORIES,
        ]);
    }

    public function store(Request $request, AuditLogger $auditLogger): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'service_type' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string'],
        ]);

        $slug = Str::slug($validated['name']);
        if (CreativeBriefTemplate::query()->where('slug', $slug)->exists()) {
            $slug .= '-'.strtolower(Str::random(4));
        }

        $template = CreativeBriefTemplate::query()->create([
            'name' => $validated['name'],
            'slug' => $slug,
            'service_type' => $validated['service_type'],
            'description' => $validated['description'] ?? null,
            'is_active' => true,
            'created_by' => $request->user()->id,
        ]);

        $auditLogger->log(
            action: 'creative_brief.template_created',
            module: 'creative_brief',
            summary: "Created creative brief template \"{$template->name}\".",
            auditable: $template,
            request: $request,
        );

        return back()->with('success', "Template \"{$template->name}\" created. Add mandatory/optional fields and asset requirements below.");
    }

    public function addField(Request $request, CreativeBriefTemplate $template): RedirectResponse
    {
        $validated = $request->validate([
            'section' => ['required', Rule::in(array_keys(CreativeBriefTemplateField::SECTIONS))],
            'label' => ['required', 'string', 'max:160'],
            'field_type' => ['required', Rule::in(['text', 'textarea', 'number', 'date', 'select'])],
            'is_required' => ['boolean'],
            'options_csv' => ['nullable', 'string'],
            'placeholder' => ['nullable', 'string', 'max:255'],
        ]);

        $fieldKey = Str::snake($validated['label']);
        $options = ! empty($validated['options_csv'])
            ? array_values(array_filter(array_map('trim', explode(',', $validated['options_csv']))))
            : null;

        CreativeBriefTemplateField::query()->updateOrCreate(
            ['template_id' => $template->id, 'field_key' => $fieldKey],
            [
                'section' => $validated['section'],
                'label' => $validated['label'],
                'field_type' => $validated['field_type'],
                'options' => $options,
                'is_required' => (bool) ($validated['is_required'] ?? false),
                'placeholder' => $validated['placeholder'] ?? null,
                'sort_order' => $template->fields()->count() + 1,
            ]
        );

        return back()->with('success', "Requirement field \"{$validated['label']}\" saved on {$template->name}.");
    }

    public function destroyField(CreativeBriefTemplateField $field): RedirectResponse
    {
        $field->delete();

        return back()->with('info', 'Template field removed.');
    }

    public function addAsset(Request $request, CreativeBriefTemplate $template): RedirectResponse
    {
        $validated = $request->validate([
            'label' => ['required', 'string', 'max:160'],
            'asset_category' => ['required', Rule::in(CreativeBriefAsset::CATEGORIES)],
            'is_required' => ['boolean'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $assetKey = Str::snake($validated['label']);

        CreativeBriefTemplateAsset::query()->updateOrCreate(
            ['template_id' => $template->id, 'asset_key' => $assetKey],
            [
                'label' => $validated['label'],
                'asset_category' => $validated['asset_category'],
                'is_required' => (bool) ($validated['is_required'] ?? false),
                'description' => $validated['description'] ?? null,
                'sort_order' => $template->requiredAssets()->count() + 1,
            ]
        );

        return back()->with('success', "Asset requirement \"{$validated['label']}\" saved on {$template->name}.");
    }

    public function destroyAsset(CreativeBriefTemplateAsset $asset): RedirectResponse
    {
        $asset->delete();

        return back()->with('info', 'Template asset requirement removed.');
    }

    public function toggleActive(CreativeBriefTemplate $template): RedirectResponse
    {
        $template->update(['is_active' => ! $template->is_active]);

        return back()->with('info', "Template \"{$template->name}\" ".($template->is_active ? 'activated' : 'deactivated').'.');
    }
}
