<?php

return [
    // Active gateway for online top-ups: "demo" (simulated, for presentations) or "wompi".
    'gateway' => env('PAYMENT_GATEWAY', 'demo'),

    // Commission shown to guardians before paying (informational; see docs/ASSUMPTIONS.md).
    // percent is in basis points (299 = 2.99 %), fixed is in minor units of the school currency.
    'fee' => [
        'demo' => ['percent_bp' => 0, 'fixed_minor' => 0],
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
