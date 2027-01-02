<?php

/** Shared schedule fields (amount, interval, first/last month) used by the expense and income forms, plus the table labels derived from them. */
return [
    'monthly_distribution' => 'Distribución mensual',
    'accounting' => 'Cálculo de liquidación',
    'on_due_date' => 'En el mes de vencimiento',
    'distribution_help' => 'Opcional para intervalos superiores a un mes: reparte la factura entre todos los meses activos para los presupuestos y los pagos de liquidación (por ejemplo, 600 EUR al año = 50 EUR al mes). El importe real de la factura no cambia. La persona pagadora debe ahorrar o adelantar el dinero. Los céntimos sobrantes se asignan a los primeros meses de cada ciclo; los cambios de precio se aplican desde el mes indicado. El último mes finaliza la distribución sin un pago de ajuste.',
    'distribution_recurring_only' => 'La distribución mensual requiere un intervalo recurrente superior a un mes.',
    'distribution_summary' => 'Distribución mensual · Factura: :amount cada :count meses · Vencimiento real este mes: :due',
    'amount' => 'Importe en euros',
    'amount_hint' => 'Importe por operación, por ejemplo, 89.99 o 1701.00. Se admite coma o punto, pero no separadores de miles.',
    'interval' => 'Repetición',
    'interval_hint' => '¿Con qué frecuencia vence el importe? «Mensual» para gastos recurrentes como el alquiler, «Anual» para una factura anual y «Único» para un solo pago.',
    'intervals' => [
        'one_off' => 'Pago único', 'monthly' => 'Mensual', 'every_3' => 'Cada 3 meses', 'every_4' => 'Cada 4 meses', 'half_yearly' => 'Semestral', 'yearly' => 'Anual',
    ],
    'start' => 'Primer mes',
    'start_hint' => 'La entrada cuenta en la liquidación a partir de este mes; por ejemplo, 2026-11.',
    'end' => 'Último mes (opcional)',
    'end_hint' => 'Este mes todavía cuenta. Déjalo vacío si la entrada no tiene fecha de finalización. Consejo: cuando aumente el importe, finaliza aquí la entrada antigua y crea otra que empiece el mes siguiente.',
    'every_x_months' => 'Cada :count meses',
    'one_off' => 'Pago único',
    'unlimited' => 'Sin límite',
];
