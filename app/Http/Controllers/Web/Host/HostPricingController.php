<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Host;

use App\Http\Controllers\Controller;
use App\Models\Listing;
use App\Models\PricingRule;
use App\Services\Pricing\PricingEngine;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * A host's own pricing rules for one listing: weekends, festival seasons, last
 * minute and early-bird discounts, longer stays. The engine still clamps every
 * result, so a mistyped percentage cannot sell a night for ₹1.
 */
class HostPricingController extends Controller
{
    /** The kinds a host can create. Occupancy rules depend on city-wide data and stay admin-only. */
    public const TYPES = [
        'weekend' => 'Weekend nights (Friday and Saturday)',
        'season' => 'A date range, such as Durga Puja or Hornbill Festival',
        'last_minute' => 'Booked close to arrival',
        'early_bird' => 'Booked far ahead',
        'length_of_stay' => 'Longer stays',
    ];

    private const MAX_RULES = 20;

    public function index(Request $request, Listing $listing): View
    {
        $this->authorize('manage', $listing);

        return view('host.pricing', [
            'listing' => $listing,
            'types' => self::TYPES,
            'rules' => PricingRule::query()->where('listing_id', $listing->id)->orderBy('priority')->orderBy('id')->get(),
        ]);
    }

    public function store(Request $request, Listing $listing): RedirectResponse
    {
        $this->authorize('manage', $listing);

        abort_if(PricingRule::query()->where('listing_id', $listing->id)->count() >= self::MAX_RULES, 422,
            'You can keep up to '.self::MAX_RULES.' rules per place.');

        $d = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'rule_type' => ['required', Rule::in(array_keys(self::TYPES))],
            // Percent, from a 50% discount to a doubled price.
            'percent' => ['required', 'numeric', 'between:-50,100', 'not_in:0'],
            'effective_from' => ['nullable', 'date', 'required_if:rule_type,season'],
            'effective_until' => ['nullable', 'date', 'after_or_equal:effective_from', 'required_if:rule_type,season'],
            'days' => ['nullable', 'integer', 'min:1', 'max:365', 'required_if:rule_type,last_minute,early_bird'],
            'nights' => ['nullable', 'integer', 'min:2', 'max:60', 'required_if:rule_type,length_of_stay'],
        ]);

        $conditions = match ($d['rule_type']) {
            'last_minute', 'early_bird' => ['days' => (int) $d['days']],
            'length_of_stay' => ['nights' => (int) $d['nights']],
            default => [],
        };

        PricingRule::query()->create([
            'name' => $d['name'],
            'scope' => 'listing',
            'scope_value' => (string) $listing->id,
            'listing_id' => $listing->id,
            'created_by' => $request->user()->id,
            'rule_type' => $d['rule_type'],
            'conditions' => $conditions ?: null,
            'adjustment_type' => 'percent',
            'adjustment_bps' => (int) round($d['percent'] * 100),
            'priority' => 100,
            'effective_from' => $d['rule_type'] === 'season' ? $d['effective_from'] : null,
            'effective_until' => $d['rule_type'] === 'season' ? $d['effective_until'] : null,
            'is_active' => true,
        ]);

        PricingEngine::forget($listing);

        return back()->with('status', 'Rule added. It applies to new quotes straight away; stays already booked keep their price.');
    }

    public function toggle(Request $request, Listing $listing, PricingRule $rule): JsonResponse|RedirectResponse
    {
        $this->authorize('manage', $listing);
        abort_unless($rule->listing_id === $listing->id, 404);

        $rule->update(['is_active' => ! $rule->is_active]);
        PricingEngine::forget($listing);

        if ($request->expectsJson()) {
            return response()->json(['active' => $rule->is_active]);
        }

        return back()->with('status', $rule->is_active ? 'Rule switched on.' : 'Rule switched off.');
    }

    public function destroy(Request $request, Listing $listing, PricingRule $rule): RedirectResponse
    {
        $this->authorize('manage', $listing);
        abort_unless($rule->listing_id === $listing->id, 404);

        $rule->delete();
        PricingEngine::forget($listing);

        return back()->with('status', 'Rule deleted.');
    }
}
