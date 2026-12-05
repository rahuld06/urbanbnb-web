<?php

namespace App\Filament\Resources\PricingRuleResource\Pages;

use App\Filament\Concerns\DownloadsCsv;
use App\Filament\Concerns\UploadsCsv;
use App\Filament\Resources\PricingRuleResource;
use App\Models\Listing;
use App\Models\PricingRule;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ListPricingRules extends ListRecords
{
    use DownloadsCsv, UploadsCsv;

    protected static string $resource = PricingRuleResource::class;

    public const UPLOAD_COLUMNS = [
        'name', 'rule_type', 'adjustment_type', 'adjustment', 'scope', 'city', 'listing_id',
        'threshold', 'days', 'nights', 'priority', 'effective_from', 'effective_until', 'is_active',
    ];

    protected function getHeaderActions(): array
    {
        return [
            $this->downloadCsvAction(),
            $this->csvUploadAction(
                name: 'uploadPricingRules',
                label: 'Upload rules',
                help: 'Adds new rules; existing rules are never changed. rule_type: weekend, season, occupancy, '
                    .'last_minute, early_bird or length_of_stay. adjustment: a percentage (-50 to 100) for percent, '
                    .'or rupees per night for fixed; negative is a discount. scope: global, city (fill city) or '
                    .'listing (fill listing_id). threshold is for occupancy, days for last_minute and early_bird, '
                    .'nights for length_of_stay. Dates are YYYY-MM-DD; a season needs both. is_active: yes or no.',
                columns: self::UPLOAD_COLUMNS,
                example: [
                    ['Weekend rate', 'weekend', 'percent', '15', 'global', '', '', '', '', '', '100', '', '', 'yes'],
                    ['Long stay discount', 'length_of_stay', 'percent', '-10', 'city', 'Shillong', '', '', '', '7', '120', '', '', 'yes'],
                    ['Christmas week', 'season', 'fixed', '800', 'global', '', '', '', '', '', '90', '2026-12-22', '2026-12-31', 'no'],
                ],
                canUse: fn () => auth()->user()?->canManageUsers() ?? false,
                saveRow: fn (array $row) => self::createRule($row),
            ),
        ];
    }

    /** @param array<string, string> $row */
    public static function createRule(array $row): PricingRule
    {
        $type = $row['rule_type'];
        $percent = $row['adjustment_type'] === 'percent';

        $data = Validator::make($row, [
            'name' => ['required', 'string', 'max:120'],
            'rule_type' => ['required', Rule::in(['weekend', 'season', 'occupancy', 'last_minute', 'early_bird', 'length_of_stay'])],
            'adjustment_type' => ['required', Rule::in(['percent', 'fixed'])],
            'adjustment' => $percent
                ? ['required', 'numeric', 'between:-50,100']
                : ['required', 'numeric', 'between:-100000,100000'],
            'scope' => ['required', Rule::in(['global', 'city', 'listing'])],
            'city' => ['required_if:scope,city', 'nullable', 'string', 'max:120'],
            'listing_id' => ['required_if:scope,listing', 'nullable', 'integer', Rule::exists('listings', 'id')],
            'threshold' => [$type === 'occupancy' ? 'required' : 'nullable', 'integer', 'between:1,100'],
            'days' => [in_array($type, ['last_minute', 'early_bird'], true) ? 'required' : 'nullable', 'integer', 'between:1,365'],
            'nights' => [$type === 'length_of_stay' ? 'required' : 'nullable', 'integer', 'between:2,90'],
            'priority' => ['required', 'integer', 'between:1,999'],
            'effective_from' => [$type === 'season' ? 'required' : 'nullable', 'date_format:Y-m-d'],
            'effective_until' => [$type === 'season' ? 'required' : 'nullable', 'date_format:Y-m-d', 'after:effective_from'],
            'is_active' => ['required', Rule::in(['yes', 'no', 'YES', 'NO', 'Yes', 'No', '1', '0'])],
        ])->validate();

        $minor = (int) round(((float) $data['adjustment']) * 100);

        if ($data['scope'] === 'city' && ! Listing::query()->where('city', $data['city'])->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['city' => "No listings in {$data['city']}."]);
        }

        return PricingRule::query()->create([
            'name' => $data['name'],
            'rule_type' => $type,
            'adjustment_type' => $data['adjustment_type'],
            'adjustment_bps' => $percent ? $minor : 0,
            'adjustment_minor' => $percent ? 0 : $minor,
            'scope' => $data['scope'],
            'scope_value' => $data['scope'] === 'city' ? $data['city'] : null,
            'listing_id' => $data['scope'] === 'listing' ? (int) $data['listing_id'] : null,
            'conditions' => array_filter([
                'threshold' => $type === 'occupancy' ? (int) $data['threshold'] : null,
                'days' => in_array($type, ['last_minute', 'early_bird'], true) ? (int) $data['days'] : null,
                'nights' => $type === 'length_of_stay' ? (int) $data['nights'] : null,
            ], fn ($v) => $v !== null) ?: null,
            'priority' => (int) $data['priority'],
            'effective_from' => $data['effective_from'] ?: null,
            'effective_until' => $data['effective_until'] ?: null,
            'is_active' => in_array(strtolower($data['is_active']), ['yes', '1'], true),
            'created_by' => auth()->id(),
        ]);
    }
}
