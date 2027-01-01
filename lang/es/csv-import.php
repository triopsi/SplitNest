<?php

/** Administrator-facing CSV workflow, matching policy and validation messages. */
return [
    'uploading' => 'Subiendo archivo…',
    'title' => 'Importar CSV',
    'upload' => '1. Subir gastos',
    'file' => 'Archivo CSV',
    'delimiter' => 'Separador',
    'read' => 'Leer archivo',

    'format' => 'CSV UTF-8, hasta 1 MiB, 500 gastos y 50 columnas. El punto y coma es el formato de exportación predeterminado de FairSnug; también se admite la coma. Se conservan las comillas, los puntos y coma y los saltos de línea dentro de las celdas entrecomilladas. Los importes utilizan coma o punto decimal, sin separadores de miles. El texto se almacena literalmente; las fórmulas nunca se ejecutan. Los apóstrofos de protección de hojas de cálculo procedentes de una exportación siguen siendo texto literal.',

    'columns' => '2. Asignar columnas',
    'columns_help' => 'Los campos obligatorios están marcados con *. Se reconocen los encabezados de exportación de FairSnug en todos los idiomas instalados y los nombres canónicos de los campos. Se ignoran ID, próximo cargo y próximo importe. Las columnas opcionales ausentes se restablecen a sus valores predeterminados: sin presupuesto, sin cambios de precio, sin notas ni fecha de finalización, y con el cobro en la fecha de vencimiento. Repartos: Alex | Sam, o Alex (60%) | Sam (40%) para porcentajes. Cambios de precio: 2027-03: 25.99 EUR | 2027-09: 28.00 EUR. Valores de reparto: equal, income, percentage, personal; cálculo: due o monthly. También funcionan los valores traducidos exportados.',
    'unmapped' => 'No importar esta columna',
    'map' => 'Continuar con las referencias',
    'references' => '3. Asignar personas y presupuestos',

    'references_help' => 'Revisa todas las asignaciones. Solo se sugiere un nombre único (sin distinguir mayúsculas y minúsculas y sin espacios al principio o al final). Los nombres duplicados requieren una selección explícita. Los números del CSV son etiquetas, nunca ID locales. Si hay nombres duplicados, cambia las etiquetas en el CSV para distinguirlos; los nombres que contienen | no se pueden resolver a partir de una lista de repartos exportada ambigua. Crea por separado las personas o presupuestos que falten y vuelve a cargar este paso.',

    'choose' => 'Elegir un destino local',
    'kinds' => [
        'payer' => 'Pagador',
        'participant' => 'Participante',
        'budget' => 'Presupuesto / fondo de ahorro',
    ],

    'mode' => 'Modo de importación',
    'modes' => [
        'new' => 'Añadir solo gastos nuevos (recomendado)',
        'all' => 'Añadir todos los gastos',
        'replace' => 'Sustituir todos los gastos',
    ],

    'mode_help' => [
        'new' => 'Omite sin cambios las coincidencias existentes; también se omiten las filas CSV repetidas idénticas.',
        'all' => 'Crea un gasto independiente por cada fila válida, incluidos los duplicados intencionados.',
        'replace' => 'Actualiza las coincidencias únicas en su lugar, crea gastos nuevos y elimina todos los gastos actuales sin coincidencia. Los reembolsos vinculados impiden la eliminación.',
    ],

    'matching' => 'La coincidencia utiliza el nombre del gasto (sin distinguir mayúsculas y minúsculas y sin espacios externos), el pagador asignado, el primer mes y el intervalo. Nunca se confía en los ID del CSV. Los importes, repartos, notas y presupuestos no cambian esta identidad. Varias coincidencias existentes o filas de entrada repetidas en conflicto requieren corrección; la sustitución rechaza identidades repetidas. Las coincidencias únicas sustituidas conservan sus ID locales y reembolsos. Cambiar una identidad crea un gasto nuevo; no traslada los reembolsos.',

    'preview' => '4. Vista previa de la importación',
    'preview_help' => 'Todavía no se ha escrito nada. Revisa cada fila, su configuración y todas las eliminaciones propuestas. Todas las filas deben ser válidas; si se produce un error, no se escribe nada. Los resúmenes mensuales guardados permanecen sin cambios.',

    'row' => 'Línea CSV',
    'result' => 'Resultado',
    'details' => 'Configuración / errores',
    'configuration' => 'Mostrar configuración importada',

    'actions' => [
        'create' => 'Crear',
        'update' => 'Sustituir en su lugar',
        'skip' => 'Omitir',
        'error' => 'Error',
        'remove' => 'Eliminar',
    ],

    'apply' => 'Aplicar esta vista previa',
    'cancel' => 'Cancelar importación',
    'confirm_replace' => 'He revisado todas las sustituciones y eliminaciones y quiero reemplazar toda la configuración de gastos.',

    'confirm_heading' => '¿Aplicar la importación CSV revisada?',
    'confirm_description' => 'Esto aplica la vista previa completa en una sola transacción. Si el archivo, las asignaciones o los datos actuales del hogar han cambiado, debes generar otra vista previa.',

    'confirm_required' => 'Confirma explícitamente primero la sustitución de toda la configuración de gastos.',
    'preview_required' => 'Crea una vista previa válida antes de importar.',

    'success' => 'Los gastos se han importado correctamente.',
    'failed' => 'La importación ha fallado. Se han revertido todos los cambios. Crea una nueva vista previa e inténtalo de nuevo.',

    'expired' => 'La sesión de carga ha caducado. Vuelve a leer el archivo.',
    'stale' => 'El origen, las asignaciones o los datos del hogar han cambiado. Crea y revisa una nueva vista previa.',

    'fix_errors' => 'Resuelve todos los errores de fila y las eliminaciones protegidas antes de importar. No se ha modificado nada.',

    'invalid_file' => 'Utiliza un archivo CSV UTF-8 de hasta 1 MiB, sin bytes NUL y con un separador compatible.',

    'quoting' => 'Comillas CSV incorrectas. Entrecomilla los campos completos y escapa una comilla duplicándola.',
    'limits' => 'Límite superado: 500 gastos, 50 columnas y 16 KiB por celda.',

    'headers_error' => 'El archivo necesita encabezados únicos y no vacíos, y al menos una fila de gastos.',
    'column_count' => 'El número de campos no coincide con el encabezado.',

    'line' => 'Línea :line',
    'duplicate_column' => 'Asigna cada columna de origen como máximo a un campo de configuración.',

    'reference_error' => 'Selecciona un destino local existente para «:name».',
    'ambiguous' => 'Identidad de gasto ambigua. Corrige los nombres o calendarios duplicados, o utiliza deliberadamente el modo de añadir todos.',

    'linked' => 'No se puede eliminar «:name» porque hay reembolsos que hacen referencia a él. Conserva una fila coincidente o reasigna primero esos reembolsos.',
    'protected' => 'Eliminación bloqueada: hay reembolsos vinculados',

    'currency_error' => 'Solo se admite EUR.',
    'interval_error' => 'Utiliza el intervalo 0, 1, 3, 4, 6 o 12.',
    'prices_error' => 'Utiliza cambios de precio como 2027-03: 25.99 EUR, separados por |.',
    'accounting_error' => 'Utiliza due o monthly, o una etiqueta de cálculo exportada.',
];
