<?php

namespace App\Modules\CreativeBrief\Services;

readonly class CompletenessReport
{
    /**
     * @param  array<int, array{key: string, label: string, section: string}>  $satisfiedFields
     * @param  array<int, array{key: string, label: string, section: string}>  $missingMandatoryFields
     * @param  array<int, array{key: string, label: string}>  $satisfiedAssets
     * @param  array<int, array{key: string, label: string}>  $missingMandatoryAssets
     * @param  array<int, array{key: string, label: string}>  $optionalPending
     */
    public function __construct(
        public bool $isComplete,
        public int $percentage,
        public int $mandatoryTotal,
        public int $mandatorySatisfied,
        public array $satisfiedFields,
        public array $missingMandatoryFields,
        public array $satisfiedAssets,
        public array $missingMandatoryAssets,
        public array $optionalPending,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'is_complete' => $this->isComplete,
            'percentage' => $this->percentage,
            'mandatory_total' => $this->mandatoryTotal,
            'mandatory_satisfied' => $this->mandatorySatisfied,
            'satisfied_fields' => $this->satisfiedFields,
            'missing_mandatory_fields' => $this->missingMandatoryFields,
            'satisfied_assets' => $this->satisfiedAssets,
            'missing_mandatory_assets' => $this->missingMandatoryAssets,
            'optional_pending' => $this->optionalPending,
        ];
    }
}
