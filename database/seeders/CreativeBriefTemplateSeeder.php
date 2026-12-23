<?php

namespace Database\Seeders;

use App\Modules\CreativeBrief\Models\CreativeBriefTemplate;
use App\Modules\CreativeBrief\Models\CreativeBriefTemplateAsset;
use App\Modules\CreativeBrief\Models\CreativeBriefTemplateField;
use Illuminate\Database\Seeder;

class CreativeBriefTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $templates = [
            [
                'slug' => 'video-production',
                'name' => 'Video Production Brief Template',
                'service_type' => 'Video Production',
                'description' => 'Standard creative & technical requirements required before video production begins.',
                'fields' => [
                    ['section' => 'creative_info', 'field_key' => 'creative_objective', 'label' => 'Creative Objective', 'field_type' => 'textarea', 'is_required' => true],
                    ['section' => 'creative_info', 'field_key' => 'target_audience', 'label' => 'Target Audience', 'field_type' => 'text', 'is_required' => true],
                    ['section' => 'creative_info', 'field_key' => 'key_message', 'label' => 'Key Message', 'field_type' => 'textarea', 'is_required' => true],
                    ['section' => 'creative_info', 'field_key' => 'desired_outcome', 'label' => 'Desired Outcome', 'field_type' => 'text', 'is_required' => false],
                    ['section' => 'deliverables_specs', 'field_key' => 'video_type', 'label' => 'Type of Video', 'field_type' => 'select', 'options' => ['Promotional', 'Explainer', 'Product Showcase', 'Social Reel', 'Documentary'], 'is_required' => true],
                    ['section' => 'deliverables_specs', 'field_key' => 'video_count', 'label' => 'Number of Videos', 'field_type' => 'number', 'is_required' => true],
                    ['section' => 'deliverables_specs', 'field_key' => 'video_duration', 'label' => 'Video Duration', 'field_type' => 'text', 'is_required' => true],
                    ['section' => 'deliverables_specs', 'field_key' => 'dimensions', 'label' => 'Dimensions / Aspect Ratio', 'field_type' => 'text', 'is_required' => true],
                    ['section' => 'deliverables_specs', 'field_key' => 'format', 'label' => 'Delivery Format', 'field_type' => 'text', 'is_required' => true],
                    ['section' => 'deliverables_specs', 'field_key' => 'publishing_platforms', 'label' => 'Publishing Platforms', 'field_type' => 'text', 'is_required' => true],
                    ['section' => 'creative_direction', 'field_key' => 'visual_style', 'label' => 'Preferred Visual Style', 'field_type' => 'text', 'is_required' => false],
                    ['section' => 'creative_direction', 'field_key' => 'brand_colours', 'label' => 'Brand Colours', 'field_type' => 'text', 'is_required' => false],
                    ['section' => 'deadline', 'field_key' => 'required_delivery_date', 'label' => 'Required Delivery Date', 'field_type' => 'date', 'is_required' => true],
                    ['section' => 'additional', 'field_key' => 'additional_instructions', 'label' => 'Additional Instructions', 'field_type' => 'textarea', 'is_required' => false],
                ],
                'assets' => [
                    ['asset_key' => 'company_logo', 'label' => 'Company Logo', 'asset_category' => 'brand_logo', 'is_required' => true, 'description' => 'High-res SVG, PNG, or AI logo file.'],
                    ['asset_key' => 'product_images', 'label' => 'Product Images', 'asset_category' => 'reference_image', 'is_required' => true, 'description' => 'Product photos or renders to feature.'],
                    ['asset_key' => 'brand_guidelines', 'label' => 'Brand Guidelines', 'asset_category' => 'document', 'is_required' => false, 'description' => 'Brand book or style guide PDF.'],
                    ['asset_key' => 'reference_videos', 'label' => 'Reference Videos', 'asset_category' => 'video', 'is_required' => false, 'description' => 'Sample clips showing desired pacing or style.'],
                ],
            ],
            [
                'slug' => 'graphic-design',
                'name' => 'Graphic Design Brief Template',
                'service_type' => 'Graphic Design',
                'description' => 'Requirements for brand identity, print, and static visual design deliverables.',
                'fields' => [
                    ['section' => 'creative_info', 'field_key' => 'creative_objective', 'label' => 'Creative Objective', 'field_type' => 'textarea', 'is_required' => true],
                    ['section' => 'creative_info', 'field_key' => 'target_audience', 'label' => 'Target Audience', 'field_type' => 'text', 'is_required' => true],
                    ['section' => 'creative_info', 'field_key' => 'key_message', 'label' => 'Key Message', 'field_type' => 'textarea', 'is_required' => true],
                    ['section' => 'deliverables_specs', 'field_key' => 'dimensions', 'label' => 'Required Dimensions', 'field_type' => 'text', 'is_required' => true],
                    ['section' => 'deliverables_specs', 'field_key' => 'format', 'label' => 'Required File Formats', 'field_type' => 'text', 'is_required' => true],
                    ['section' => 'creative_direction', 'field_key' => 'brand_colours', 'label' => 'Brand Colours & Typography', 'field_type' => 'text', 'is_required' => false],
                    ['section' => 'deadline', 'field_key' => 'required_delivery_date', 'label' => 'Required Delivery Date', 'field_type' => 'date', 'is_required' => true],
                ],
                'assets' => [
                    ['asset_key' => 'company_logo', 'label' => 'Company Logo', 'asset_category' => 'brand_logo', 'is_required' => true, 'description' => 'Vector or transparent PNG logo.'],
                    ['asset_key' => 'brand_guidelines', 'label' => 'Brand Guidelines', 'asset_category' => 'document', 'is_required' => false, 'description' => 'Brand style guide if available.'],
                ],
            ],
            [
                'slug' => 'social-media-content',
                'name' => 'Social Media Content Brief Template',
                'service_type' => 'Social Media Content',
                'description' => 'Requirements for recurring or campaign social media content packages.',
                'fields' => [
                    ['section' => 'creative_info', 'field_key' => 'creative_objective', 'label' => 'Campaign Objective', 'field_type' => 'textarea', 'is_required' => true],
                    ['section' => 'creative_info', 'field_key' => 'target_audience', 'label' => 'Target Audience', 'field_type' => 'text', 'is_required' => true],
                    ['section' => 'creative_info', 'field_key' => 'key_message', 'label' => 'Key Message', 'field_type' => 'textarea', 'is_required' => true],
                    ['section' => 'deliverables_specs', 'field_key' => 'publishing_platforms', 'label' => 'Publishing Platforms', 'field_type' => 'text', 'is_required' => true],
                    ['section' => 'deliverables_specs', 'field_key' => 'deliverables_count', 'label' => 'Number of Posts / Assets', 'field_type' => 'number', 'is_required' => true],
                    ['section' => 'deadline', 'field_key' => 'required_delivery_date', 'label' => 'Required Delivery Date', 'field_type' => 'date', 'is_required' => true],
                ],
                'assets' => [
                    ['asset_key' => 'company_logo', 'label' => 'Company Logo', 'asset_category' => 'brand_logo', 'is_required' => true, 'description' => 'Brand logo for overlays.'],
                    ['asset_key' => 'product_images', 'label' => 'Campaign Photos / Media', 'asset_category' => 'reference_image', 'is_required' => false, 'description' => 'Optional photography to include.'],
                ],
            ],
        ];

        foreach ($templates as $tplData) {
            $template = CreativeBriefTemplate::query()->firstOrCreate(
                ['slug' => $tplData['slug']],
                [
                    'name' => $tplData['name'],
                    'service_type' => $tplData['service_type'],
                    'description' => $tplData['description'],
                    'is_active' => true,
                ]
            );

            foreach ($tplData['fields'] as $idx => $field) {
                CreativeBriefTemplateField::query()->firstOrCreate(
                    ['template_id' => $template->id, 'field_key' => $field['field_key']],
                    [
                        'section' => $field['section'],
                        'label' => $field['label'],
                        'field_type' => $field['field_type'],
                        'options' => $field['options'] ?? null,
                        'is_required' => $field['is_required'],
                        'sort_order' => $idx + 1,
                    ]
                );
            }

            foreach ($tplData['assets'] as $idx => $asset) {
                CreativeBriefTemplateAsset::query()->firstOrCreate(
                    ['template_id' => $template->id, 'asset_key' => $asset['asset_key']],
                    [
                        'label' => $asset['label'],
                        'asset_category' => $asset['asset_category'],
                        'is_required' => $asset['is_required'],
                        'description' => $asset['description'],
                        'sort_order' => $idx + 1,
                    ]
                );
            }
        }
    }
}
