<?php

/** Backup page and the household ZIP export/import. */
return [
    'title' => 'Copia de seguridad',
    'export' => 'Descargar copia de seguridad',
    'import' => 'Restaurar copia de seguridad',
    'import_heading' => '¿Restaurar la copia de seguridad y sustituir todos los datos?',
    'import_description' => 'Los datos persistentes de la aplicación, incluidas las cuentas, las claves de acceso, la configuración, los presupuestos y los cierres mensuales, se sustituirán por los de la copia de seguridad. Después, inicia sesión con una cuenta incluida en la copia. Las copias antiguas del hogar no modifican las cuentas ni la configuración del sistema.',
    'file' => 'Archivo de copia de seguridad (.zip)',
    'imported' => 'Copia de seguridad restaurada. Se han sustituido todos los datos.',
    'imported_accounts' => 'Copia de seguridad completa restaurada. Inicia sesión de nuevo con una cuenta restaurada.',
    'imported_legacy' => 'Copia antigua del hogar restaurada. Se han conservado las cuentas y la configuración del sistema.',
    'import_failed' => 'Error al importar',
    'view' => [
        'title' => 'Copias de seguridad y migración',
        'intro' => 'La copia de seguridad contiene <b>participantes, presupuestos, ingresos, gastos, cierres mensuales, cuentas de usuario con hashes de contraseñas, claves de acceso, invitaciones, configuración del sistema y diseños personales del panel</b>. La restauración sustituye todos los datos correspondientes. Las sumas de comprobación detectan conjuntos de datos dañados o modificados antes de importarlos.',
        'users' => 'Después de una restauración completa, utiliza las cuentas y contraseñas incluidas en la copia. Las sesiones existentes y los enlaces para restablecer contraseñas se descartan. El ZIP contiene datos confidenciales de las cuentas: guárdalo de forma segura y privada.',
    ],
    'scope' => [
        'limits' => 'La copia restaura los datos de la aplicación en una instalación compatible de SplitNest. Configura los ajustes y credenciales del servidor del archivo .env, como las conexiones de base de datos y SMTP, en la instalación de destino. No se incluyen sesiones, cachés, colas ni archivos temporales. Las claves de acceso siguen vinculadas a su dominio original; si cambias de dominio, inicia sesión con una contraseña y registra de nuevo las claves de acceso.',
        'legacy' => 'Las copias de versiones anteriores siguen siendo importables, pero solo contienen los datos del hogar guardados en aquel momento. No es posible recuperar de ellas las cuentas ni los ajustes que falten; los existentes se conservan.',
    ],
    'errors' => [
        'export_failed' => 'No se ha podido crear la copia de seguridad completa. Comprueba el espacio disponible y los permisos de escritura.',
        'unsupported_format' => 'No es una copia de seguridad compatible con SplitNest o su manifiesto está dañado.',
        'checksum' => 'El conjunto de datos «:table» está dañado o se ha modificado después de exportarlo.',
        'restore_failed' => 'La copia de seguridad no es compatible con el esquema actual de la base de datos o contiene datos no válidos. No se han sustituido los datos existentes.',
        'no_admin' => 'Esta copia contiene cuentas de usuario, pero ningún administrador. Se ha detenido la restauración para proteger el acceso.',
        'not_zip' => 'El archivo no es un archivo ZIP legible.',
        'missing_table' => 'Falta el conjunto de datos «:table» en el archivo o está dañado.',
        'invalid_rows' => 'El conjunto de datos «:table» contiene filas no válidas.',
    ],
];
