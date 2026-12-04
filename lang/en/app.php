<?php

// UI texts and labels for stored codes. Keep in sync with lang/es/app.php.
return [
    'name' => 'School Lunch',
    'tagline' => 'Prepaid school lunches for students, guardians and schools.',
    'phase' => 'Phase 0: data model and architecture. Screens are not available yet.',
    'demo_banner' => 'DEMO: all data is fictitious. Do not enter real information.',
    'license' => 'Free software under the AGPL-3.0 license.',

    'movement_types' => [
        'PURCHASE' => 'Purchase',
        'CONSUMPTION' => 'Meal',
        'ADJUSTMENT' => 'Adjustment',
        'REVERSAL' => 'Reversal',
        'REFUND' => 'Refund',
    ],
    'top_up_channels' => [
        'CASH' => 'Cash',
        'TRANSFER' => 'Bank transfer',
        'GATEWAY' => 'Online payment',
    ],
    'statuses' => [
        'PENDING' => 'Pending',
        'APPROVED' => 'Approved',
        'REJECTED' => 'Rejected',
        'VOIDED' => 'Voided',
        'ERROR' => 'Error',
    ],
    'relationships' => [
        'MOTHER' => 'Mother',
        'FATHER' => 'Father',
        'GRANDMOTHER' => 'Grandmother',
        'GRANDFATHER' => 'Grandfather',
        'AUNT' => 'Aunt',
        'UNCLE' => 'Uncle',
        'SIBLING' => 'Sibling',
        'LEGAL_GUARDIAN' => 'Legal guardian',
        'OTHER' => 'Other',
    ],
];
