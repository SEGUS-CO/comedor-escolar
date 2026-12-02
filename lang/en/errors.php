<?php

// Business error codes raised by the database (MESSAGE = code, parameters in DETAIL as JSON).
// Translated by App\Support\DatabaseError. Keep in sync with lang/es/errors.php.
return [
    'NO_SCHOOL_CONTEXT' => 'No school selected for this request.',
    'INSUFFICIENT_BALANCE' => 'Insufficient balance: the student has :balance meal(s) left.',
    'ALREADY_CONSUMED_TODAY' => 'The student already had lunch on :date.',
    'STUDENT_ACCOUNT_NOT_FOUND' => 'The student has no active account in this school.',
    'MOVEMENT_NOT_FOUND' => 'The movement does not exist in this school.',
    'NO_ACTIVE_PRICE' => 'There is no meal price in force on :date.',
    'INVALID_IDEMPOTENCY_KEY' => 'Invalid operation key. Please try again.',
    'IDEMPOTENCY_KEY_REUSED' => 'This operation key was already used for a different operation.',
    'INVALID_TOKEN' => 'Unknown or revoked QR code.',
    'IMMUTABLE_RECORD' => 'This record cannot be modified or deleted. Record a correction instead.',
    'QR_TOKEN_IMMUTABLE' => 'A QR code cannot be modified: revoke it and issue a new one.',
    'QR_TOKEN_REVOKED_FOREVER' => 'A revoked QR code cannot be reactivated.',
    'REVERSAL_REASON_REQUIRED' => 'A reversal requires a reason.',
    'REVERSAL_ACCOUNT_MISMATCH' => 'A reversal must belong to the same account as the original movement.',
    'REVERSAL_OF_REVERSAL' => 'A reversal cannot be reversed; record an adjustment instead.',
    'REVERSAL_QUANTITY_MISMATCH' => 'The reversal must have the opposite quantity (:expected).',
    'ALREADY_REVERSED' => 'This movement was already reversed.',
    'CURRENCY_MISMATCH' => 'The currency :given does not match the school currency (:school_currency).',
    'CURRENCY_LOCKED' => 'The school currency cannot be changed once it has prices, top-ups or movements.',
    'INVALID_TIMEZONE' => 'Unknown time zone: :timezone.',
    'ROLLBACK_REFUSED_MONEY_RECORDS_EXIST' => 'The migration cannot be undone: money records exist.',
];
