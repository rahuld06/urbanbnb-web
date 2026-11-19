<?php

/*
| Defaults for the dynamic pricing engine. An admin can change all of these
| from Pricing rules in the panel.
|
| The engine starts OFF. A pricing engine that switches itself on by default is
| how a marketplace wakes up to rooms sold at a tenth of their price.
*/
return [
    'enabled' => (int) env('PRICING_ENGINE_ENABLED', 0),

    // Absolute floor and ceiling per night, in paise. 0 means no limit.
    'global_min_minor' => (int) env('PRICING_GLOBAL_MIN_MINOR', 50_000),      // ₹500
    'global_max_minor' => (int) env('PRICING_GLOBAL_MAX_MINOR', 10_000_000),  // ₹1,00,000

    // How far a rule may move a price from what the host set, as a percentage.
    'min_percent_of_base' => (int) env('PRICING_MIN_PERCENT', 60),
    'max_percent_of_base' => (int) env('PRICING_MAX_PERCENT', 200),
];
