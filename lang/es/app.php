<?php

// UI texts and labels for stored codes. Keep in sync with lang/en/app.php.
return [
    'name' => 'Comedor Escolar',
    'tagline' => 'Almuerzos escolares prepagados para alumnos, acudientes y colegios.',
    'phase' => 'Fase 0: modelo de datos y arquitectura. Todavía no hay pantallas.',
    'demo_banner' => 'DEMOSTRACIÓN: todos los datos son ficticios. No registre información real.',
    'license' => 'Software libre bajo la licencia AGPL-3.0.',

    'movement_types' => [
        'PURCHASE' => 'Compra',
        'CONSUMPTION' => 'Almuerzo',
        'ADJUSTMENT' => 'Ajuste',
        'REVERSAL' => 'Reverso',
        'REFUND' => 'Devolución',
    ],
    'top_up_channels' => [
        'CASH' => 'Efectivo',
        'TRANSFER' => 'Transferencia',
        'GATEWAY' => 'Pago en línea',
    ],
    'statuses' => [
        'PENDING' => 'Pendiente',
        'APPROVED' => 'Aprobado',
        'REJECTED' => 'Rechazado',
        'VOIDED' => 'Anulado',
        'ERROR' => 'Error',
    ],
    'relationships' => [
        'MOTHER' => 'Madre',
        'FATHER' => 'Padre',
        'GRANDMOTHER' => 'Abuela',
        'GRANDFATHER' => 'Abuelo',
        'AUNT' => 'Tía',
        'UNCLE' => 'Tío',
        'SIBLING' => 'Hermano(a)',
        'LEGAL_GUARDIAN' => 'Tutor legal',
        'OTHER' => 'Otro',
    ],
];
