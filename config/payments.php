<?php

return [
    // Active gateway for online top-ups: "demo" (simulated, for presentations) or "wompi".
    'gateway' => env('PAYMENT_GATEWAY', 'demo'),

    // Gateway commission: shown to guardians, and added to the amount charged when the school's
    // gateway_fee_mode is GUARDIAN_PAYS (see docs/ASSUMPTIONS.md). percent is in basis points
    // (265 = 2.65 %), fixed is in minor units of the school currency. The demo gateway uses example
    // rates so the setting is visible in presentations; it never charges anything.
    'fee' => [
        'demo' => ['percent_bp' => (int) env('DEMO_FEE_PERCENT_BP', 265), 'fixed_minor' => (int) env('DEMO_FEE_FIXED_MINOR', 70000)],
        'wompi' => ['percent_bp' => (int) env('WOMPI_FEE_PERCENT_BP', 265), 'fixed_minor' => (int) env('WOMPI_FEE_FIXED_MINOR', 70000)],
    ],

    'demo' => [
        // Signs the simulated webhook exactly like a real gateway would.
        'secret' => env('DEMO_GATEWAY_SECRET', 'demo-gateway-local-secret'),
    ],

    'wompi' => [
        'public_key' => env('WOMPI_PUBLIC_KEY'),
        'integrity_secret' => env('WOMPI_INTEGRITY_SECRET'),
        'events_secret' => env('WOMPI_EVENTS_SECRET'),
        'checkout_url' => env('WOMPI_CHECKOUT_URL', 'https://checkout.wompi.co/p/'),
    ],
];
