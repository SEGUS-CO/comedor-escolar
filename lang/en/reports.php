<?php

return [
    'type' => 'Report',
    'types' => ['consumptions' => 'Meals', 'top_ups' => 'Top-ups', 'balances' => 'Current balances', 'movements' => 'Movements'],
    'from' => 'From',
    'to' => 'To',
    'show' => 'Show',
    'excel' => 'Export to Excel',
    'rows' => '{1} :count row|[0,*] :count rows',
    'preview_note' => 'showing the first :count; the Excel file has all of them',
    'none' => 'No data for this range.',
    'file' => ':type :from to :to',
    'yes' => 'Yes',
    'no' => 'No',
    'columns' => [
        'date' => 'Date', 'code' => 'Code', 'student' => 'Student', 'grade' => 'Grade', 'value' => 'Value',
        'number' => 'Receipt', 'channel' => 'Payment method', 'status' => 'Status', 'meals' => 'Meals', 'total' => 'Total',
        'low' => 'Low balance', 'type' => 'Type', 'balance' => 'Balance after', 'reason' => 'Reason', 'user' => 'Recorded by',
    ],
];
