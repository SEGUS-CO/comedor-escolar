<?php

// Business error codes raised by the database. Keep in sync with lang/en/errors.php.
return [
    'NO_SCHOOL_CONTEXT' => 'No hay un colegio seleccionado para esta operación.',
    'INSUFFICIENT_BALANCE' => 'Saldo insuficiente: al alumno le quedan :balance almuerzo(s).',
    'ALREADY_CONSUMED_TODAY' => 'El alumno ya registró su almuerzo del :date.',
    'STUDENT_ACCOUNT_NOT_FOUND' => 'El alumno no tiene una cuenta activa en este colegio.',
    'MOVEMENT_NOT_FOUND' => 'El movimiento no existe en este colegio.',
    'NO_ACTIVE_PRICE' => 'No hay precio de almuerzo vigente para el :date.',
    'INVALID_IDEMPOTENCY_KEY' => 'Clave de operación inválida. Intente de nuevo.',
    'IDEMPOTENCY_KEY_REUSED' => 'Esta clave de operación ya se usó para otra operación.',
    'INVALID_TOKEN' => 'Código QR desconocido o revocado.',
    'IMMUTABLE_RECORD' => 'Este registro no se puede modificar ni borrar. Registre una corrección.',
    'QR_TOKEN_IMMUTABLE' => 'Un código QR no se modifica: revóquelo y emita uno nuevo.',
    'QR_TOKEN_REVOKED_FOREVER' => 'Un código QR revocado no se puede reactivar.',
    'REVERSAL_REASON_REQUIRED' => 'El reverso requiere un motivo.',
    'REVERSAL_ACCOUNT_MISMATCH' => 'El reverso debe ser de la misma cuenta que el movimiento original.',
    'REVERSAL_OF_REVERSAL' => 'Un reverso no se reversa; registre un ajuste.',
    'REVERSAL_QUANTITY_MISMATCH' => 'El reverso debe tener la cantidad opuesta (:expected).',
    'ALREADY_REVERSED' => 'Este movimiento ya fue reversado.',
    'CURRENCY_MISMATCH' => 'La moneda :given no coincide con la del colegio (:school_currency).',
    'CURRENCY_LOCKED' => 'La moneda del colegio no se puede cambiar cuando ya tiene precios, recargas o movimientos.',
    'INVALID_TIMEZONE' => 'Zona horaria desconocida: :timezone.',
    'ROLLBACK_REFUSED_MONEY_RECORDS_EXIST' => 'La migración no se puede deshacer: hay registros de dinero.',
];
