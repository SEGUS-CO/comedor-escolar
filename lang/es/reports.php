<?php

return [
    'type' => 'Reporte',
    'types' => ['consumptions' => 'Consumos', 'top_ups' => 'Recargas', 'balances' => 'Saldos actuales', 'movements' => 'Movimientos'],
    'from' => 'Desde',
    'to' => 'Hasta',
    'show' => 'Ver',
    'excel' => 'Exportar a Excel',
    'rows' => '{1} :count fila|[0,*] :count filas',
    'preview_note' => 'se muestran las primeras :count; el Excel trae todas',
    'none' => 'Sin datos para ese rango.',
    'file' => ':type :from a :to',
    'yes' => 'Sí',
    'no' => 'No',
    'columns' => [
        'date' => 'Fecha', 'code' => 'Código', 'student' => 'Alumno', 'grade' => 'Grado', 'value' => 'Valor',
        'number' => 'Comprobante', 'channel' => 'Medio de pago', 'status' => 'Estado', 'meals' => 'Almuerzos', 'total' => 'Total',
        'low' => 'Saldo bajo', 'type' => 'Tipo', 'balance' => 'Saldo después', 'reason' => 'Motivo', 'user' => 'Registró',
    ],
];
