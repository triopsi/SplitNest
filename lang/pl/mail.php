<?php

/**
 * Wiadomości e-mail: podsumowanie zamknięcia miesiąca, zaproszenie do gospodarstwa domowego i resetowanie hasła.
 */
return [
    'closing_subject' => ':app – zestawienie za :month',
    'closing_heading' => 'Zestawienie za :month',
    'closing_attachment' => ':app-Zestawienie-:month.pdf',
    'pdf_note' => 'Pełne zestawienie znajduje się w załączonym pliku PDF.',
    'default_body' => "Witaj {name},\n\nzestawienie za {monat} jest gotowe i zostało dołączone w formacie PDF.\n\nTwoje przelewy rozliczeniowe:\n{ueberweisungen}\n\nPozdrawiamy\nSplitNest",
    'no_transfers' => 'Brak — wszystko jest rozliczone.',
    'transfer_line' => '- :amount do :name',
    'closing_reminder' => [
        'automatic_deadline' => 'Ustawiony automatyczny termin zamknięcia: :deadline. Przed tym terminem sprawdź plan miesięczny.',
        'subject' => ':app – Otwarty plan miesięczny :month',
        'title' => 'Twój plan miesięczny jest nadal otwarty',
        'body' => 'Plan miesięczny za :month nie został jeszcze zamknięty. Sprawdź go w przeglądzie miesięcznym i zamknij, gdy będzie gotowy.',
        'button' => 'Sprawdź plan miesięczny',
        'footer' => 'Otrzymujesz to przypomnienie jako administrator. Możesz zmienić lub wyłączyć przypomnienia w Ustawienia → Przypomnienia o zamknięciu.',
    ],
    'password_reset' => [
        'subject' => ':app – Resetowanie hasła',
        'title' => 'Zresetuj hasło',
        'intro' => 'Otrzymaliśmy prośbę o zresetowanie hasła do Twojego konta :app. Ustaw nowe hasło, korzystając z poniższego przycisku:',
        'button' => 'Zresetuj hasło',
        'validity' => 'Ten link jest ważny przez :minutes minut i można go użyć tylko raz.',
        'fallback' => 'Jeśli przycisk nie działa, skopiuj ten link i wklej go w przeglądarce:',
        'ignore' => 'Jeśli nie prosiłeś o zresetowanie hasła, możesz zignorować tę wiadomość e-mail. Twoje hasło pozostanie bez zmian.',
    ],
    'invitation' => [
        'subject' => ':app – Zaproszenie do gospodarstwa domowego',
        'body' => "Witaj!\n\nOtrzymujesz zaproszenie do dołączenia do gospodarstwa domowego w aplikacji :app.\n\nUtwórz konto, korzystając z tego linku:\n:url\n\nLink jest ważny przez :hours godzin i można go użyć tylko raz. Po tym czasie administrator będzie musiał wysłać Ci nowe zaproszenie.\n\nJeśli nie spodziewałeś się tego zaproszenia, możesz po prostu zignorować tę wiadomość e-mail.",
        'title' => 'Witamy w :app!',
        'intro' => 'Otrzymujesz zaproszenie do dołączenia do gospodarstwa domowego w aplikacji :app. Utwórz konto jednym kliknięciem:',
        'button' => 'Utwórz konto',
        'validity' => 'Link jest ważny przez :hours godzin i można go użyć tylko raz. Po tym czasie administrator będzie musiał wysłać Ci nowe zaproszenie.',
        'fallback' => 'Jeśli przycisk nie działa, skopiuj ten link i wklej go w przeglądarce:',
        'ignore' => 'Jeśli nie spodziewałeś się tego zaproszenia, możesz po prostu zignorować tę wiadomość e-mail.',
    ],
];
