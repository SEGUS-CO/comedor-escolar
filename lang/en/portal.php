<?php

return [
    'title' => 'My students',
    'buy' => 'Buy meals',
    'buy_for' => 'Buy meals for :name',
    'history' => 'History',
    'no_students' => 'No students are linked to your account. Please contact the school.',
    'low_alert' => '{0} No meals left: top up so they can have lunch.|{1} Only one meal left.|[2,*] Only :count meals left.',
    'alert_info' => 'We will e-mail you when a student\'s balance reaches :count meals or fewer.',
    'how_many' => 'How many meals?',
    'minimum' => '{1} Minimum purchase: :count meal.|[0,*] Minimum purchase: :count meals.',
    'fee' => 'Estimated gateway commission',
    'fee_note' => 'The school pays the commission: you only pay the meals.',
    'pay' => 'Pay with :gateway',
    'gateways' => ['demo' => 'the demo gateway', 'wompi' => 'Wompi'],
    'gateway_unsupported' => 'Online payment is not available for this school\'s currency.',
    'payment_title' => 'Payment status',
    'payment_status' => [
        'APPROVED' => 'Payment approved! The meals are available now.',
        'PENDING' => 'Payment in progress. We will let you know when it is confirmed.',
        'REJECTED' => 'The payment was declined. Nothing was charged.',
        'VOIDED' => 'The payment was voided.',
    ],
    'reference' => 'Reference',
    'back' => 'Back to my students',
];
