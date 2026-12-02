<?php

return [
    'title' => 'Adjustment or refund',
    'kind' => 'Type',
    'kinds' => ['ADD' => 'Adjustment: add meals', 'REMOVE' => 'Adjustment: remove meals', 'REFUND' => 'Refund in money'],
    'quantity' => 'Meals',
    'reason' => 'Reason (required)',
    'submit' => 'Record',
    'note' => 'It goes into the movement ledger with its reason and author; it cannot be deleted.',
    'done' => ['ADD' => 'Adjustment recorded: meals added.', 'REMOVE' => 'Adjustment recorded: meals removed.', 'REFUND' => 'Refund recorded.'],
];
