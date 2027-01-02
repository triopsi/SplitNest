<?php

/** Income resource: form and table. */
return [
    'label' => 'Ingreso', 'plural' => 'Ingresos',
    'help' => [
        'title' => 'Cómo interpretar los ingresos del hogar',
        'intro' => 'Esta lista contiene los ingresos de todas las personas del hogar, no solo el dinero que recibes tú. «Destinatario» identifica a la persona que recibe el dinero a efectos de la liquidación.',
        'recipient_title' => 'El destinatario no es quien envía el dinero',
        'recipient_text' => 'En el caso de un salario neto, la persona asignada recibe ese salario. La entrada no representa una transferencia entre participantes. Puedes incluir el origen original en el nombre, por ejemplo, «Salario de la empresa» o «Ayuda por cuidado infantil transferida».',
        'forwarding_title' => 'Registra el dinero transferido solo una vez',
        'forwarding_text' => 'Cuando una ayuda por cuidado infantil se transfiere a otro participante, registra el ingreso una sola vez en su destinatario final. Selecciona como pagadora a la persona que realiza la transferencia. La ayuda no debe incluirse también en los ingresos de esa persona para el cálculo del reparto. Activa la opción del plan de transferencias si el pago transferido debe aparecer allí. Déjala desactivada si se gestiona por separado.',
        'payments_title' => 'Pagador y destinatario en el plan de transferencias',
        'payments_text' => 'Para dinero transferido, selecciona como pagadora a la persona que lo envía y como destinataria a quien lo utilizará. Para una aportación procedente de fuera del hogar, introduce un pagador externo. Activa «Mostrar también este pago en el plan de transferencias» para planificar estos importes junto con la compensación del hogar. Siguen siendo los mismos ingresos del cálculo y nunca se contabilizan dos veces.',
        'allocation_title' => 'Distingue entre salarios, presupuestos y reembolsos',
        'allocation_text' => 'La opción «Incluir en los ingresos para el reparto de gastos» determina tu proporción basada en los ingresos. Asigna la prestación por hijo y la ayuda por cuidado infantil al mismo presupuesto del niño con esta opción desactivada; asigna también a ese presupuesto los gastos correspondientes. Para una aportación de Netflix, desactiva la opción y selecciona la factura de Netflix en «Reembolso de». Solo se reparten según la regla elegida los gastos que queden sin cubrir.',
    ],
    'fields' => [
        'name' => 'Nombre', 'name_placeholder' => 'Salario neto', 'participant' => 'Destinatario',
        'participant_hint' => '¿Quién debe recibir y utilizar este dinero en el plan mensual? Registra un pago transferido una sola vez en su destinatario final. Si es necesario, indica quién lo paga e incluye el pago en el plan de transferencias.',
    ],
    'table' => ['name' => 'Nombre', 'participant' => 'Destinatario', 'amount' => 'Importe', 'from' => 'Desde', 'until' => 'Hasta', 'interval' => 'Intervalo'],
];
