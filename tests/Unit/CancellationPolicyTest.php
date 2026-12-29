<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Cancellation\CancellationPolicy;
use App\Services\Cancellation\CancellationTiers;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class CancellationPolicyTest extends TestCase
{
    use RefreshDatabase;

    private function bps(string $policy, string $hoursBefore): int
    {
        $arrival = CarbonImmutable::parse('2026-12-20 14:00:00');

        return CancellationPolicy::refundBps(CancellationTiers::find($policy)['steps'], $arrival, $arrival->modify($hoursBefore));
    }

    public function test_every_configured_policy_ends_in_a_catch_all_step_and_never_exceeds_full(): void
    {
        foreach (CancellationTiers::all() as $key => $policy) {
            $steps = $policy['steps'];
            $this->assertSame(0, (int) end($steps)[0], "$key must end with a step that always matches (0 hours)");
            foreach ($steps as [$h, $b]) {
                $this->assertGreaterThanOrEqual(0, $b);
                $this->assertLessThanOrEqual(10_000, $b);
            }
            $bps = array_column($steps, 1);
            $sorted = $bps;
            rsort($sorted);
            $this->assertSame($sorted, $bps, "$key refunds can only shrink as arrival gets closer");
        }
    }

    public function test_the_admin_defaults_match_the_config_file(): void
    {
        $this->assertSame(config('cancellation.policies'), CancellationTiers::all());
    }

    public function test_refund_never_grows_as_arrival_approaches(): void
    {
        foreach (array_keys(CancellationTiers::all()) as $key) {
            $last = 10_001;
            foreach (['-60 days', '-14 days', '-7 days', '-5 days', '-2 days', '-30 hours', '-1 hour', '+3 hours'] as $when) {
                $now = $this->bps($key, $when);
                $this->assertLessThanOrEqual($last, $now, "$key at $when");
                $last = $now;
            }
        }
    }

    public function test_the_tiers_behave_as_their_summaries_say(): void
    {
        $this->assertSame(10_000, $this->bps('platform', '+3 hours'), 'platform: full until arrival is verified');
        $this->assertSame([10_000, 10_000, 5_000], [$this->bps('flexible', '-3 days'), $this->bps('flexible', '-25 hours'), $this->bps('flexible', '-23 hours')]);
        $this->assertSame([10_000, 5_000, 0], [$this->bps('moderate', '-6 days'), $this->bps('moderate', '-3 days'), $this->bps('moderate', '-1 day')]);
        $this->assertSame([10_000, 5_000, 0], [$this->bps('strict', '-15 days'), $this->bps('strict', '-8 days'), $this->bps('strict', '-2 days')]);
        $this->assertSame(0, $this->bps('strict', '+3 hours'));
    }

    public function test_an_unknown_policy_falls_back_to_the_default(): void
    {
        $this->assertSame($this->bps((string) config('cancellation.default'), '-10 days'), $this->bps('made_up', '-10 days'));
        $this->assertFalse(CancellationPolicy::exists('made_up'));
        $this->assertTrue(CancellationPolicy::exists('strict'));
    }

    public function test_strict_is_never_kinder_than_flexible(): void
    {
        foreach (['-60 days', '-10 days', '-3 days', '-30 hours', '-5 hours'] as $when) {
            $this->assertLessThanOrEqual($this->bps('flexible', $when), $this->bps('strict', $when), $when);
        }
    }

    public function test_money_rounds_to_the_paisa_and_the_deposit_is_untouched(): void
    {
        $arrival = CarbonImmutable::parse('2026-12-20 14:00:00');
        $r = CancellationPolicy::refund(CancellationTiers::find('flexible')['steps'], $arrival, $arrival->modify('-60 days'), 333_333, 150_000);

        $this->assertSame(333_333, $r['stay_refund_minor']);
        $this->assertSame(150_000, $r['deposit_refund_minor']);

        $half = CancellationPolicy::refund(CancellationTiers::find('moderate')['steps'], $arrival, $arrival->modify('-3 days'), 100_001, 0);
        $this->assertContains($half['bps'], [0, 5_000, 10_000]);
        $this->assertSame((int) round(100_001 * $half['bps'] / 10_000), $half['stay_refund_minor']);
    }
}
