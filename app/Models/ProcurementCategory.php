<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProcurementCategory extends Model
{
    public const MODE_SVP = 'Small Value Procurement (Section 34)';

    public const SVP_GROUP_LABELS = [
        'SVP1' => 'SVP1 — Small Value Procurement',
        'SVP2' => 'SVP2 — Small Value Procurement',
        'SVP3' => 'SVP3 — Small Value Procurement',
        'SVP4' => 'SVP4 — Small Value Procurement',
    ];

    protected $fillable = [
        'svp_code',
        'name',
        'mode_of_procurement',
        'uacs_code',
        'budget_class',
        'tracking_type',
        'order_document_type',
        'audit_requirement',
        'checklist_items',
        'is_active',
    ];

    protected $casts = [
        'checklist_items' => 'array',
        'is_active' => 'boolean',
    ];

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeSvpOnly($query)
    {
        return $query->whereNotNull('svp_code')
            ->where('svp_code', 'like', 'SVP%')
            ->orderBy('svp_code', 'asc')
            ->orderBy('id', 'asc');
    }

    public function getSvpGroupLabelAttribute(): string
    {
        return self::SVP_GROUP_LABELS[$this->svp_code] ?? ($this->svp_code ?: self::MODE_SVP);
    }

    public function getRequiredChecklistCountAttribute(): int
    {
        return collect($this->checklist_items ?? [])
            ->where('required', true)
            ->count();
    }

    public function getOptionalChecklistCountAttribute(): int
    {
        return collect($this->checklist_items ?? [])
            ->where('required', false)
            ->count();
    }

    /**
     * Official Small Value Procurement (Section 34) document checklists keyed by SVP code
     * from PhilHealth Corporate Memorandum No. 2026-0001 (Annex A, SVP1–SVP4).
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    public static function svpChecklists(): array
    {
        $commonPrefix = [
            [
                'number' => 1,
                'label' => 'Endorsement / Memo from the originating office',
                'presentation' => 'original',
                'required' => true,
            ],
            [
                'number' => 2,
                'label' => 'Purchase Request (PR)',
                'presentation' => '3 original copies',
                'required' => true,
            ],
            [
                'number' => 3,
                'label' => 'Approved Budget for the Contract (ABC) with attached ABC Computation approved by the Head of Office',
                'presentation' => '2 original copies',
                'required' => true,
            ],
            [
                'number' => 4,
                'label' => 'Approved Annual Procurement Plan (APP) or APP Amendment or Supplemental APP with attached approved Corporate Memorandum (with stamped "master copy")',
                'presentation' => 'copy',
                'required' => true,
            ],
            [
                'number' => 5,
                'label' => 'Project Procurement Management Plan (PPMP) or PPMP Amendment or Supplemental PPMP with attached Market Scoping and Completed Staff Work (CSW) Certification',
                'presentation' => 'copy',
                'required' => true,
            ],
        ];

        $buildChecklist = static function (string $prefix, array $extraItems) use ($commonPrefix): array {
            $all = array_merge($commonPrefix, $extraItems);

            return array_map(static function (array $item) use ($prefix): array {
                return [
                    'key' => strtolower($prefix) . '_' . $item['number'],
                    'number' => $item['number'],
                    'label' => $item['label'],
                    'presentation' => $item['presentation'],
                    'required' => (bool) $item['required'],
                ];
            }, $all);
        };

        return [
            'SVP1' => $buildChecklist('SVP1', [
                [
                    'number' => 6,
                    'label' => 'Technical Specifications (Goods & Services) or Terms of Reference (TOR) (Consulting Services) or Scope of Work (Infrastructure) signed based on DSA and respective award criterion and evaluation criteria',
                    'presentation' => 'original',
                    'required' => true,
                ],
                [
                    'number' => 7,
                    'label' => 'Abstract of Quotations (for determination of ABC) with valid quotations from at least three (3) suppliers',
                    'presentation' => 'original',
                    'required' => true,
                ],
                [
                    'number' => 8,
                    'label' => 'Distribution List for supplies and equipment',
                    'presentation' => 'if applicable - original',
                    'required' => false,
                ],
                [
                    'number' => 9,
                    'label' => 'Sample/Prototype approved by the End-User/Head of Office, if customized',
                    'presentation' => 'if applicable - original',
                    'required' => false,
                ],
            ]),
            'SVP2' => $buildChecklist('SVP2', [
                [
                    'number' => 6,
                    'label' => 'Technical Specifications signed based on DSA',
                    'presentation' => 'original',
                    'required' => true,
                ],
                [
                    'number' => 7,
                    'label' => 'Abstract of Quotations (for determination of ABC) with valid quotations from at least three (3) suppliers',
                    'presentation' => 'if applicable - original',
                    'required' => false,
                ],
                [
                    'number' => 8,
                    'label' => 'Pre/Post Repair Inspection Report Form (for repairs)',
                    'presentation' => 'original',
                    'required' => true,
                ],
                [
                    'number' => 9,
                    'label' => 'Process Checklist',
                    'presentation' => 'if applicable - copy',
                    'required' => false,
                ],
                [
                    'number' => 10,
                    'label' => 'Cost of Repair',
                    'presentation' => 'copy',
                    'required' => true,
                ],
                [
                    'number' => 11,
                    'label' => 'Equipment Repair History',
                    'presentation' => 'if applicable - copy',
                    'required' => false,
                ],
                [
                    'number' => 12,
                    'label' => 'Property Acknowledgement Receipt (PAR)',
                    'presentation' => 'if applicable - copy',
                    'required' => false,
                ],
                [
                    'number' => 13,
                    'label' => 'Certification',
                    'presentation' => 'if applicable - copy',
                    'required' => false,
                ],
                [
                    'number' => 14,
                    'label' => 'Technical Evaluation and Repair Form',
                    'presentation' => 'if applicable - copy',
                    'required' => false,
                ],
            ]),
            'SVP3' => $buildChecklist('SVP3', [
                [
                    'number' => 6,
                    'label' => 'Technical Specifications signed based on DSA',
                    'presentation' => 'original',
                    'required' => true,
                ],
                [
                    'number' => 7,
                    'label' => 'Sample/Prototype approved by the End-User/Head of Office, if customized',
                    'presentation' => 'if applicable - copy',
                    'required' => false,
                ],
                [
                    'number' => 8,
                    'label' => 'Distribution list for supplies and equipment',
                    'presentation' => 'if applicable - original',
                    'required' => false,
                ],
            ]),
            'SVP4' => $buildChecklist('SVP4', [
                [
                    'number' => 6,
                    'label' => 'Technical Specifications signed based on DSA',
                    'presentation' => 'original',
                    'required' => true,
                ],
                [
                    'number' => 7,
                    'label' => 'Sample/Prototype approved by the End-User/Head of Office, if customized',
                    'presentation' => 'if applicable - copy',
                    'required' => false,
                ],
                [
                    'number' => 8,
                    'label' => 'Distribution list for supplies and equipment',
                    'presentation' => 'if applicable - original',
                    'required' => false,
                ],
                [
                    'number' => 9,
                    'label' => 'Proof of Non-availability of Common-Use Supplies and Equipment (CSE) at Virtual Store: (a) Certificate of Non-Availability of Stocks (CNAS); or (b) Printed form of the webpage or a screenshot of the webpage showing the date and time it was accessed',
                    'presentation' => 'copy',
                    'required' => true,
                ],
            ]),
        ];
    }

    /**
     * Canonical individual Small Value Procurement categories grouped under SVP1–SVP4
     * from PhilHealth Corporate Memorandum No. 2026-0001.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function svpDefinitions(): array
    {
        $checklists = self::svpChecklists();

        $catalog = [
            // SVP1 categories
            ['svp_code' => 'SVP1', 'name' => 'Catering Services', 'tracking_type' => 'SERVICE'],
            ['svp_code' => 'SVP1', 'name' => 'Training Providers', 'tracking_type' => 'SERVICE'],
            ['svp_code' => 'SVP1', 'name' => 'Marketing & Promotional Items - Customized', 'tracking_type' => 'CONSUMABLE'],
            ['svp_code' => 'SVP1', 'name' => 'Give-Away', 'tracking_type' => 'CONSUMABLE'],
            ['svp_code' => 'SVP1', 'name' => 'Leasehold Improvements', 'tracking_type' => 'SERVICE'],

            // SVP2 category
            ['svp_code' => 'SVP2', 'name' => 'Repairs and Maintenance (Motor Vehicle, Appliances, Office Equipment, IT Equipment, etc.) - applicable for items outside the warranty', 'tracking_type' => 'SERVICE'],

            // SVP3 category
            ['svp_code' => 'SVP3', 'name' => 'Non-Common-Use Supplies and Equipment (Non-CSE), non-bulk procurement', 'tracking_type' => 'CONSUMABLE'],

            // SVP4 category
            ['svp_code' => 'SVP4', 'name' => 'Common-Use Supplies and Equipment (CSE)', 'tracking_type' => 'CONSUMABLE'],
        ];

        return array_map(static function (array $row) use ($checklists): array {
            $code = $row['svp_code'];
            $items = $checklists[$code];

            return [
                'svp_code' => $code,
                'name' => $row['name'],
                'mode_of_procurement' => self::MODE_SVP,
                'uacs_code' => null,
                'budget_class' => 'MOOE',
                'tracking_type' => $row['tracking_type'],
                'order_document_type' => $code === 'SVP2' ? 'JO' : 'PO',
                'audit_requirement' => "PhilHealth CM 2026-0001 — {$code} Checklist (" . count($items) . ' documents)',
                'checklist_items' => $items,
            ];
        }, $catalog);
    }

    /**
     * Return categories grouped by SVP code for dropdown menus (e.g. x-form-select).
     *
     * @return array<string, array<string, string>>
     */
    public static function groupedDropdownOptions(): array
    {
        $grouped = [];

        foreach (self::svpOnly()->active()->get() as $cat) {
            $groupHeader = self::SVP_GROUP_LABELS[$cat->svp_code]
                ?? "{$cat->svp_code} — " . ($cat->mode_of_procurement ?: self::MODE_SVP);
            $grouped[$groupHeader][$cat->name] = $cat->name;
        }

        return $grouped;
    }

    /**
     * Find a canonical SVP category definition by category name or SVP code.
     *
     * @return array<string, mixed>|null
     */
    public static function findSvpDefinition(?string $categoryNameOrCode): ?array
    {
        if (empty($categoryNameOrCode)) {
            return null;
        }

        $needle = mb_strtolower(trim($categoryNameOrCode));

        foreach (self::svpDefinitions() as $definition) {
            if (mb_strtolower($definition['name']) === $needle) {
                return $definition;
            }
        }

        foreach (self::svpDefinitions() as $definition) {
            if (
                mb_strtolower($definition['svp_code']) === $needle
                || str_starts_with($needle, '[' . mb_strtolower($definition['svp_code']) . ']')
            ) {
                return $definition;
            }
        }

        return null;
    }
}
