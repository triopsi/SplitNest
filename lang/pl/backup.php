<?php

/**
 * Strona kopii zapasowej oraz eksportu/importu danych gospodarstwa domowego w formacie ZIP.
 */
return [
    'title' => 'Kopia zapasowa',
    'export' => 'Pobierz kopię zapasową',
    'import' => 'Przywróć kopię zapasową',
    'import_heading' => 'Przywrócić kopię zapasową i zastąpić wszystkie dane?',
    'import_description' => 'Dane aplikacji, w tym konta, klucze dostępu, ustawienia, budżety i miesięczne rozliczenia, zostaną zastąpione danymi z kopii zapasowej. Po zakończeniu należy ponownie zalogować się na konto znajdujące się w kopii zapasowej. Starsze kopie zapasowe gospodarstwa domowego nie zmieniają kont ani ustawień.',
    'file' => 'Plik kopii zapasowej (.zip)',
    'imported' => 'Kopia zapasowa została przywrócona. Wszystkie dane zostały zastąpione.',
    'imported_accounts' => 'Pełna kopia zapasowa została przywrócona. Zaloguj się ponownie przy użyciu przywróconego konta.',
    'imported_legacy' => 'Przywrócono starszą kopię zapasową gospodarstwa domowego. Konta i ustawienia systemowe zostały zachowane.',
    'import_failed' => 'Przywracanie kopii zapasowej nie powiodło się',
    'view' => [
        'title' => 'Kopia zapasowa i przenoszenie danych',
        'intro' => 'Kopia zapasowa zawiera <b>uczestników, budżety, przychody, wydatki, miesięczne rozliczenia, konta użytkowników wraz z hasłami w postaci skrótów, klucze dostępu, zaproszenia, ustawienia systemowe oraz osobiste układy pulpitów</b>. Przywrócenie kopii zastępuje wszystkie odpowiadające im dane. Sumy kontrolne wykrywają uszkodzone lub zmodyfikowane dane przed rozpoczęciem importu.',
        'users' => 'Po pełnym przywróceniu kopii zapasowej użyj kont i haseł zapisanych w tej kopii. Dotychczasowe sesje i linki do resetowania haseł zostaną unieważnione. Plik ZIP zawiera poufne dane kont — przechowuj go w bezpiecznym i prywatnym miejscu.',
    ],
    'scope' => [
        'limits' => 'Kopia zapasowa przywraca dane aplikacji w zgodnej instalacji SplitNest. W instalacji docelowej skonfiguruj ustawienia serwera i dane dostępowe z pliku .env, takie jak połączenie z bazą danych i serwerem SMTP. Sesje, pamięć podręczna, kolejki i tymczasowo przesłane pliki nie są uwzględniane w kopii. Klucze dostępu pozostają powiązane z pierwotną domeną. Po zmianie domeny zaloguj się przy użyciu hasła i ponownie zarejestruj klucze dostępu.',
        'legacy' => 'Kopie zapasowe ze starszych wersji aplikacji nadal można importować, ale zawierają wyłącznie dane gospodarstwa domowego zapisane w tamtym czasie. Brakujących kont i ustawień nie można odzyskać z takich kopii — istniejące dane zostaną zachowane.',
    ],
    'errors' => [
        'export_failed' => 'Nie udało się utworzyć pełnej kopii zapasowej. Sprawdź dostępne miejsce na dysku i uprawnienia do zapisu.',
        'unsupported_format' => 'To nie jest obsługiwana kopia zapasowa SplitNest lub jej plik manifestu jest uszkodzony.',
        'checksum' => 'Zbiór danych „:table” jest uszkodzony lub został zmodyfikowany po wyeksportowaniu.',
        'restore_failed' => 'Kopia zapasowa jest niezgodna z aktualną strukturą bazy danych lub zawiera nieprawidłowe dane. Istniejące dane nie zostały zastąpione.',
        'no_admin' => 'Ta kopia zapasowa zawiera konta użytkowników, ale nie zawiera konta administratora. Przywracanie zostało przerwane w celu ochrony dostępu do aplikacji.',

        'not_zip' => 'Plik nie jest prawidłowym lub możliwym do odczytania archiwum ZIP.',
        'missing_table' => 'W pliku brakuje zbioru danych „:table” lub jest on uszkodzony.',
        'invalid_rows' => 'Zbiór danych „:table” zawiera nieprawidłowe rekordy.',
    ],
];
