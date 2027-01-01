<?php

/** System settings page. */
return [
    'title' => 'Ajustes', 'dashboard' => 'Resumen mensual', 'dashboard_open_month' => 'Abrir por defecto el siguiente mes pendiente',
    'dashboard_open_month_hint' => 'Al abrir el resumen mensual sin seleccionar un mes, comienza por el primer mes abierto a partir de hoy. Se omiten los meses cerrados consecutivos. Desactiva esta opción para empezar siempre por el mes natural actual. Los meses seleccionados manualmente y los marcadores siguen disponibles.',
    'save' => 'Guardar', 'avatars' => 'Avatares', 'avatars_desc' => 'Mostrar imágenes de perfil basadas en la dirección de correo electrónico registrada.', 'gravatar' => 'Usar Gravatar',
    'gravatar_hint' => 'Cuando está activado, las imágenes de Gravatar aparecen arriba a la derecha para el usuario que ha iniciado sesión y en todos los lugares donde se menciona a participantes con una dirección de correo. Las imágenes se cargan desde gravatar.com.',
    'gravatar_style' => 'Estilo alternativo', 'gravatar_style_hint' => 'Qué imagen muestra Gravatar cuando no existe una imagen de cuenta.',
    'gravatar_styles' => ['initials' => 'Iniciales', 'identicon' => 'Identicon', 'monsterid' => 'MonsterID', 'wavatar' => 'Wavatar', 'retro' => 'Retro', 'robohash' => 'Robohash', 'mp' => 'Persona misteriosa', 'blank' => 'En blanco'],
    'closing_mail' => 'Correo de cierre', 'mail_body' => 'Texto del correo',
    'mail_body_hint' => 'Al cerrar un mes, todos los participantes con dirección de correo reciben el resumen en PDF y su plan de pagos por correo electrónico. Marcadores: {name} = nombre del participante, {monat} = mes de liquidación, {ueberweisungen} = lista de pagos del participante.',
    'closing_reminders' => 'Recordatorios de cierre', 'closing_reminder_enabled' => 'Recordar a los administradores los planes mensuales abiertos', 'closing_reminder_target' => 'Mes sobre el que avisar',
    'closing_reminder_targets' => ['current' => 'Mes natural actual (recordatorio anticipado)', 'previous' => 'Mes natural anterior (recordatorio retrospectivo)'],
    'closing_reminder_day' => 'Día del mes', 'closing_reminder_time' => 'Hora',
    'closing_reminder_hint' => 'Desactivado de forma predeterminada. Requiere correo electrónico configurado y el programador de Laravel en ejecución (consulta README). Utiliza :timezone. Los días inexistentes se trasladan al último día del mes. Los horarios que ya hayan pasado se recuperan durante ese mes natural. Se omiten los meses cerrados. Los recordatorios correctos se envían una vez al mes por cada dirección de correo de administrador; los fallos se reintentan después de 15 minutos. Al cambiar o desactivar este horario se cancelan los reintentos pendientes.',
    'automatic_closing' => 'Cierre automático', 'automatic_closing_enabled' => 'Cerrar automáticamente los planes mensuales vencidos y enviar los resúmenes por correo', 'automatic_closing_target' => 'Mes que se va a cerrar',
    'automatic_closing_targets' => ['current' => 'Mes natural actual', 'previous' => 'Mes natural anterior'], 'automatic_closing_day' => 'Día de cierre', 'automatic_closing_time' => 'Hora de cierre', 'automatic_closing_user' => 'Administrador responsable',
    'automatic_closing_order_hint' => 'Si los recordatorios están activados, su hora para el mismo mes de destino debe ser anterior a este plazo, incluso en los meses cortos.',
    'automatic_closing_order_error' => 'La fecha límite del cierre automático debe ser posterior al recordatorio del mismo mes, incluido febrero. Elige un día u hora de recordatorio anterior o cierra durante el mes siguiente.',
    'automatic_closing_hint' => 'Desactivado de forma predeterminada. Utiliza :timezone y las comprobaciones habituales de cierre, guarda una instantánea inmutable y envía los resúmenes a los participantes. Los días inexistentes se trasladan al último día del mes. Una fecha límite ya pasada se procesa en la siguiente ejecución del programador. Los meses cerrados automáticamente permanecen abiertos si los reabres para corregirlos; vuelve a cerrarlos manualmente. Al cambiar estos ajustes se cancelan los reintentos pendientes.',
    'saved' => 'Ajustes guardados.',
];
