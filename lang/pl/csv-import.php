<?php

/** Proces importowania plików CSV, przypisywania kolumn i komunikaty walidacyjne dla administratora. */
return [
    'uploading' => 'Przesyłanie pliku…',
    'title' => 'Import CSV',
    'upload' => '1. Prześlij wydatki',
    'file' => 'Plik CSV',
    'delimiter' => 'Separator',
    'read' => 'Odczytaj plik',

    'format' => 'Plik CSV w kodowaniu UTF-8, maksymalnie 1 MiB, 500 wydatków i 50 kolumn. Średnik jest domyślnym separatorem w plikach eksportowanych przez SplitNest; obsługiwany jest również przecinek. Cudzysłowy, średniki i podziały wierszy wewnątrz ujętych w cudzysłowy komórek są zachowywane. Kwoty mogą używać przecinka lub kropki jako separatora dziesiętnego, bez separatorów tysięcy. Tekst jest zapisywany dosłownie; formuły nigdy nie są wykonywane. Apostrofy zabezpieczające arkusze kalkulacyjne, dodane podczas eksportu, pozostają zwykłym tekstem.',

    'columns' => '2. Przypisz kolumny',
    'columns_help' => 'Pola wymagane są oznaczone symbolem *. Rozpoznawane są nagłówki eksportowe SplitNest w języku niemieckim, angielskim i polskim oraz standardowe nazwy pól. Kolumny ID, następny termin płatności i następna kwota są ignorowane. Brakujące kolumny opcjonalne oznaczają: brak przypisanego budżetu, brak zmian cen, brak notatek, brak daty zakończenia oraz rozliczenie w dniu terminu płatności. Udziały: Alex | Sam lub Alex (60%) | Sam (40%) w przypadku udziałów procentowych. Zmiany cen: 2027-03: 25.99 PLN | 2027-09: 28.00 PLN. Wartości podziału: równy, według dochodów, procentowy, indywidualny; sposób naliczania: termin płatności lub miesięcznie. Obsługiwane są również wyeksportowane wartości przetłumaczone.',

    'unmapped' => 'Nie importuj tej kolumny',
    'map' => 'Przejdź do przypisywania pozycji',
    'references' => '3. Przypisz osoby i budżety',

    'references_help' => 'Sprawdź każde przypisanie. Propozycja automatycznego przypisania pojawia się wyłącznie wtedy, gdy istnieje jedna zgodna nazwa (bez uwzględniania wielkości liter i otaczających spacji). W przypadku powtarzających się nazw wymagany jest jawny wybór. Liczby w pliku CSV są traktowane jako etykiety, nigdy jako lokalne identyfikatory. Aby rozróżnić osoby o takich samych nazwach, zmień ich etykiety w pliku CSV. Nazwy zawierające znak | nie mogą zostać jednoznacznie rozpoznane na podstawie niejednoznacznej listy wyeksportowanych udziałów. Utwórz brakujące osoby lub budżety osobno, a następnie ponownie wczytaj ten etap.',

    'choose' => 'Wybierz lokalną pozycję docelową',
    'kinds' => [
        'payer' => 'Płatnik',
        'participant' => 'Uczestnik',
        'budget' => 'Budżet / pula oszczędnościowa',
    ],

    'mode' => 'Tryb importu',
    'modes' => [
        'new' => 'Dodaj tylko nowe wydatki (zalecane)',
        'all' => 'Dodaj wszystkie wydatki',
        'replace' => 'Zastąp wszystkie wydatki',
    ],

    'mode_help' => [
        'new' => 'Pomiń istniejące odpowiedniki bez wprowadzania zmian. Identyczne, powtarzające się wiersze CSV również zostaną pominięte.',
        'all' => 'Utwórz osobny wydatek dla każdego prawidłowego wiersza, również dla celowo powtórzonych pozycji.',
        'replace' => 'Zaktualizuj jednoznacznie dopasowane pozycje, utwórz nowe wydatki i usuń wszystkie aktualne wydatki, które nie mają odpowiednika w pliku. Powiązane zwroty kosztów blokują usunięcie.',
    ],

    'matching' => 'Dopasowanie odbywa się na podstawie nazwy wydatku (bez uwzględniania wielkości liter i otaczających spacji), przypisanego płatnika, pierwszego miesiąca oraz interwału. Identyfikatory CSV nigdy nie są traktowane jako wiarygodne. Kwoty, udziały, notatki i budżety nie wpływają na identyfikację wydatku. Wiele istniejących dopasowań lub sprzeczne, powtarzające się wiersze wejściowe wymagają poprawienia. Tryb zastępowania odrzuca powtarzające się identyfikacje wydatków. Jednoznacznie dopasowane pozycje podczas zastępowania zachowują swoje lokalne identyfikatory i powiązane zwroty kosztów. Zmiana danych identyfikujących tworzy nowy wydatek; zwroty kosztów nie są do niego przenoszone.',

    'preview' => '4. Podgląd importu',
    'preview_help' => 'Żadne dane nie zostały jeszcze zapisane. Sprawdź każdy wiersz, jego konfigurację oraz wszystkie proponowane usunięcia. Wszystkie wiersze muszą być prawidłowe; wystąpienie błędu oznacza, że żadne dane nie zostaną zapisane. Zapisane miesięczne rozliczenia pozostaną bez zmian.',

    'row' => 'Wiersz CSV',
    'result' => 'Wynik',
    'details' => 'Konfiguracja / błędy',
    'configuration' => 'Pokaż importowaną konfigurację',

    'actions' => [
        'create' => 'Utwórz',
        'update' => 'Zastąp istniejącą pozycję',
        'skip' => 'Pomiń',
        'error' => 'Błąd',
        'remove' => 'Usuń',
    ],

    'apply' => 'Zastosuj podgląd importu',
    'cancel' => 'Anuluj import',
    'confirm_replace' => 'Sprawdziłem wszystkie zastąpienia i usunięcia. Chcę zastąpić całą konfigurację wydatków.',

    'confirm_heading' => 'Zastosować sprawdzony import CSV?',
    'confirm_description' => 'Ta operacja zastosuje cały podgląd w ramach jednej transakcji. Jeśli plik, przypisania lub aktualne dane gospodarstwa domowego uległy zmianie, należy ponownie wygenerować podgląd.',

    'confirm_required' => 'Najpierw wyraźnie potwierdź chęć zastąpienia całej konfiguracji wydatków.',
    'preview_required' => 'Przed importem wygeneruj prawidłowy podgląd.',

    'success' => 'Wydatki zostały pomyślnie zaimportowane.',
    'failed' => 'Import nie powiódł się. Wszystkie zmiany zostały wycofane. Wygeneruj nowy podgląd i spróbuj ponownie.',

    'expired' => 'Sesja przesyłania pliku wygasła. Odczytaj plik ponownie.',
    'stale' => 'Źródło danych, przypisania lub dane gospodarstwa domowego uległy zmianie. Wygeneruj i sprawdź nowy podgląd.',

    'fix_errors' => 'Przed importem usuń wszystkie błędy wierszy i problemy blokujące usunięcie pozycji. Żadne dane nie zostały zmienione.',

    'invalid_file' => 'Użyj pliku CSV w kodowaniu UTF-8, o rozmiarze nie większym niż 1 MiB, bez bajtów NUL i z obsługiwanym separatorem.',

    'quoting' => 'Nieprawidłowe użycie cudzysłowów w pliku CSV. Obejmuj całe pola cudzysłowami, a znak cudzysłowu zapisuj jako dwa cudzysłowy.',
    'limits' => 'Przekroczono limity: maksymalnie 500 wydatków, 50 kolumn i 16 KiB na komórkę.',

    'headers_error' => 'Plik musi zawierać unikalne, niepuste nagłówki oraz co najmniej jeden wiersz z wydatkiem.',
    'column_count' => 'Liczba pól nie odpowiada liczbie nagłówków.',

    'line' => 'Wiersz :line',
    'duplicate_column' => 'Każdą kolumnę źródłową można przypisać maksymalnie do jednego pola konfiguracji.',

    'reference_error' => 'Wybierz istniejącą lokalną pozycję docelową dla „:name”.',
    'ambiguous' => 'Nie można jednoznacznie dopasować wydatku. Popraw powtarzające się nazwy lub harmonogramy albo celowo wybierz tryb dodawania wszystkich pozycji.',

    'linked' => 'Nie można usunąć pozycji „:name”, ponieważ są z nią powiązane zwroty kosztów. Pozostaw odpowiadający jej wiersz lub najpierw przypisz te zwroty do innej pozycji.',
    'protected' => 'Usunięcie zablokowane: powiązane zwroty kosztów.',

    'currency_error' => 'Obsługiwana jest wyłącznie waluta PLN.',
    'interval_error' => 'Użyj interwału: 0, 1, 3, 4, 6 lub 12.',
    'prices_error' => 'Wprowadź zmiany cen w formacie np. 2027-03: 25.99 PLN, oddzielając kolejne wartości znakiem |.',
    'accounting_error' => 'Użyj wartości „termin płatności” lub „miesięcznie”, albo wyeksportowanej etykiety sposobu naliczania.',
];
