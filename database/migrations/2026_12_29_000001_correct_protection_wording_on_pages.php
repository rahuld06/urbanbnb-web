<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Money is held until after check-out, not until arrival. Only text that still has our old sentences changes. */
return new class extends Migration
{
    private const CHANGES = [
        ['how-urbanbnb-protection-works', 'excerpt', 'Your money sits with us, not the host, until you have arrived and checked the place.', 'Your money sits with us, not the host, until after your stay.'],
        ['about-us', 'excerpt', 'hold the money until the guest has arrived.', 'hold the money until the stay is over.'],
        ['about-us', 'body', 'Holding the money until the guest is standing in the property fixes the incentive', 'Holding the money until after check-out fixes the incentive'],
    ];

    public function up(): void
    {
        foreach (self::CHANGES as [$slug, $column, $old, $new]) {
            $this->swap($slug, $column, $old, $new);
        }
    }

    public function down(): void
    {
        foreach (self::CHANGES as [$slug, $column, $old, $new]) {
            $this->swap($slug, $column, $new, $old);
        }
    }

    private function swap(string $slug, string $column, string $from, string $to): void
    {
        $text = DB::table('pages')->where('slug', $slug)->value($column);

        if (is_string($text) && str_contains($text, $from)) {
            DB::table('pages')->where('slug', $slug)->update([$column => str_replace($from, $to, $text), 'updated_at' => now()]);
        }
    }
};
