<?php

/**
 * Einstellungs-Seite.
 */
return [
    'title' => 'Einstellungen',
    'dashboard' => 'Monatsübersicht',
    'dashboard_open_month' => 'Standardmäßig den nächsten offenen Monat anzeigen',
    'dashboard_open_month_hint' => 'Beim Öffnen der Monatsübersicht ohne Monatsauswahl wird ab heute der erste offene Monat angezeigt. Bereits abgeschlossene Folgemonate werden übersprungen. Deaktivieren, um immer mit dem aktuellen Kalendermonat zu starten. Manuelle Auswahl und Lesezeichen bleiben erhalten.',
    'save' => 'Speichern',
    'avatars' => 'Avatare',
    'avatars_desc' => 'Profilbilder anhand der hinterlegten E-Mail-Adresse anzeigen.',
    'gravatar' => 'Gravatar verwenden',
    'gravatar_hint' => 'Wenn aktiv, erscheinen Gravatar-Bilder beim angemeldeten Benutzer oben rechts und überall dort, wo Teilnehmer mit E-Mail-Adresse genannt werden. Die Bilder werden von gravatar.com geladen.',
    'gravatar_style' => 'Ersatzbild-Stil',
    'gravatar_style_hint' => 'Welches Bild Gravatar zeigt, wenn kein Konto-Bild existiert.',
    'gravatar_styles' => [
        'initials' => 'Initialen',
        'identicon' => 'Identicon',
        'monsterid' => 'MonsterID',
        'wavatar' => 'Wavatar',
        'retro' => 'Retro',
        'robohash' => 'Robohash',
        'mp' => 'Mystery-Person',
        'blank' => 'Leer',
    ],
    'closing_mail' => 'E-Mail beim Monatsabschluss',
    'mail_body' => 'E-Mail-Text',
    'mail_body_hint' => 'Beim Abschließen eines Monats erhalten alle Teilnehmer mit E-Mail-Adresse die Abrechnung als PDF und ihren Zahlungsplan per E-Mail. Platzhalter: {name} = Teilnehmername, {monat} = Abrechnungsmonat, {ueberweisungen} = Liste der Zahlungen des Teilnehmers.',
    'saved' => 'Einstellungen gespeichert.',
];
