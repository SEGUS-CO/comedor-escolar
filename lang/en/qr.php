<?php

return [
    'issued' => 'QR issued. The previous one no longer works.',
    'revoked' => 'QR revoked. The student needs a new one.',
    'stickers' => [
        'intro' => 'Generate a letter sheet of stickers with each student\'s QR, name, grade and code, to stick in their planner.',
        'all_grades' => 'All grades',
        'students' => '{1} :count student|[0,*] :count students',
        'warning' => 'For security the clear QR is never stored: generating the sheet issues NEW codes, and those students\' previous stickers stop working.',
        'confirm_label' => 'I understand the previous stickers will stop working',
        'generate' => 'Generate and print stickers',
        'printed' => '{1} :count sticker ready to print.|[0,*] :count stickers ready to print.',
        'print' => 'Print',
    ],
];
