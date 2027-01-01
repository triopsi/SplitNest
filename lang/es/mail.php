<?php

/** E-mails: closing summary, household invitation and password reset. */
return [
    'closing_subject' => 'Resumen de :app :month',
    'closing_heading' => 'Resumen :month',
    'closing_attachment' => ':app-Resumen-:month.pdf',
    'pdf_note' => 'Se adjunta el resumen completo en formato PDF.',
    'default_body' => "Hola {name},\n\nel resumen de {monat} está listo y se adjunta en formato PDF.\n\nTus pagos de compensación:\n{ueberweisungen}\n\nUn saludo,\nSplitNest",
    'no_transfers' => 'Ninguno: las cuentas están saldadas.',
    'transfer_line' => '- :amount a :name',
    'closing_reminder' => [
        'automatic_deadline' => 'Fecha límite de cierre automático configurada: :deadline. Revisa el plan mensual antes de esa fecha.',
        'subject' => ':app – Plan mensual pendiente :month', 'title' => 'Tu plan mensual sigue abierto',
        'body' => 'El plan mensual de :month todavía no se ha cerrado. Revísalo en el resumen mensual y ciérralo cuando esté listo.',
        'button' => 'Revisar el plan mensual',
        'footer' => 'Recibes este recordatorio como administrador. Puedes cambiar o desactivar los recordatorios en Ajustes → Recordatorios de cierre.',
    ],
    'password_reset' => [
        'subject' => ':app – Restablecer tu contraseña', 'title' => 'Restablece tu contraseña',
        'intro' => 'Hemos recibido una solicitud para restablecer la contraseña de tu cuenta de :app. Elige una contraseña nueva con el botón siguiente:',
        'button' => 'Restablecer contraseña', 'validity' => 'Este enlace es válido durante :minutes minutos y solo se puede utilizar una vez.',
        'fallback' => 'Si el botón no funciona, copia este enlace en tu navegador:',
        'ignore' => 'Si no has solicitado restablecer la contraseña, puedes ignorar este correo. Tu contraseña no cambiará.',
    ],
    'invitation' => [
        'subject' => ':app – Invitación al hogar',
        'body' => "¡Hola!\n\nTe han invitado a unirte a un hogar en :app.\n\nCrea tu cuenta mediante este enlace:\n:url\n\nEl enlace es válido durante :hours horas y solo se puede utilizar una vez. Después, un administrador tendrá que volver a invitarte.\n\nSi no esperabas esta invitación, puedes ignorar este correo.",
        'title' => '¡Te damos la bienvenida a :app!',
        'intro' => 'Te han invitado a unirte al hogar de :app. Crea tu cuenta con un solo clic:',
        'button' => 'Crear cuenta', 'validity' => 'El enlace es válido durante :hours horas y solo se puede utilizar una vez. Después, un administrador tendrá que volver a invitarte.',
        'fallback' => 'Si el botón no funciona, copia este enlace en tu navegador:',
        'ignore' => 'Si no esperabas esta invitación, puedes ignorar este correo.',
    ],
];
