<?php

namespace App\Modules\CreativeBrief\Services;

use App\Modules\CreativeBrief\Models\CreativeBrief;
use App\Modules\CreativeBrief\Models\CreativeBriefAsset;

class BriefCompletenessValidator
{
    /**
     * Evaluate a project-specific Creative Brief against its selected template's
     * mandatory & optional fields and actual uploaded files.
     */
    public function evaluate(CreativeBrief $brief): CompletenessReport
    {
        $brief->loadMissing(['template.fields', 'template.requiredAssets', 'assets']);

        $template = $brief->template;
        if (! $template) {
            return new CompletenessReport(
                isComplete: false,
                percentage: 0,
                mandatoryTotal: 1,
                mandatorySatisfied: 0,
                satisfiedFields: [],
                missingMandatoryFields: [['key' => 'template_id', 'label' => 'Creative Brief Template', 'section' => 'creative_info']],
                satisfiedAssets: [],
                missingMandatoryAssets: [],
                optionalPending: [],
            );
        }

        $values = $brief->field_values ?? [];
        $satisfiedFields = [];
        $missingMandatoryFields = [];
        $optionalPending = [];

        foreach ($template->fields as $field) {
            $raw = $values[$field->field_key] ?? null;
            $hasValue = $raw !== null && trim((string) $raw) !== '';

            if ($hasValue) {
                $satisfiedFields[] = [
                    'key' => $field->field_key,
                    'label' => $field->label,
                    'section' => $field->section,
                ];
            } elseif ($field->is_required) {
                $missingMandatoryFields[] = [
                    'key' => $field->field_key,
                    'label' => $field->label,
                    'section' => $field->section,
                ];
            } else {
                $optionalPending[] = [
                    'key' => $field->field_key,
                    'label' => $field->label,
                ];
            }
        }

        $satisfiedAssets = [];
        $missingMandatoryAssets = [];

        foreach ($template->requiredAssets as $reqAsset) {
            // Only an actual uploaded file associated with this asset slot satisfies the requirement
            $uploaded = $brief->assets->first(function (CreativeBriefAsset $asset) use ($reqAsset) {
                $matchesSlot = $asset->template_asset_id === $reqAsset->id
                    || $asset->asset_key === $reqAsset->asset_key;

                return $matchesSlot && $asset->hasUploadedFile();
            });

            if ($uploaded) {
                $satisfiedAssets[] = [
                    'key' => $reqAsset->asset_key,
                    'label' => $reqAsset->label,
                ];
            } elseif ($reqAsset->is_required) {
                $missingMandatoryAssets[] = [
                    'key' => $reqAsset->asset_key,
                    'label' => $reqAsset->label,
                ];
            } else {
                $optionalPending[] = [
                    'key' => $reqAsset->asset_key,
                    'label' => $reqAsset->label,
                ];
            }
        }

        $mandatoryFieldsTotal = $template->fields->where('is_required', true)->count();
        $mandatoryAssetsTotal = $template->requiredAssets->where('is_required', true)->count();
        $mandatoryTotal = $mandatoryFieldsTotal + $mandatoryAssetsTotal;
        $mandatorySatisfied = $mandatoryTotal - (count($missingMandatoryFields) + count($missingMandatoryAssets));

        $isComplete = count($missingMandatoryFields) === 0 && count($missingMandatoryAssets) === 0;
        $percentage = $mandatoryTotal > 0
            ? (int) round(($mandatorySatisfied / $mandatoryTotal) * 100)
            : 100;

        return new CompletenessReport(
            isComplete: $isComplete,
            percentage: $percentage,
            mandatoryTotal: $mandatoryTotal,
            mandatorySatisfied: max(0, $mandatorySatisfied),
            satisfiedFields: $satisfiedFields,
            missingMandatoryFields: $missingMandatoryFields,
            satisfiedAssets: $satisfiedAssets,
            missingMandatoryAssets: $missingMandatoryAssets,
            optionalPending: $optionalPending,
        );
    }

    public function syncBriefCompleteness(CreativeBrief $brief): CompletenessReport
    {
        $report = $this->evaluate($brief);

        $brief->forceFill([
            'is_complete' => $report->isComplete,
            'completion_percentage' => $report->percentage,
        ])->saveQuietly();

        return $report;
    }
}
