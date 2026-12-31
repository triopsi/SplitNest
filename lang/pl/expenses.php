<?php

/**
 * Moduł wydatków: formularz, tabela, metody podziału kosztów i walidacja danych.
 */
return [
    'label' => 'Wydatek',
    'plural' => 'Wydatki',
    'without_budget' => 'Bez budżetu / puli oszczędnościowej',

    'export' => [
        'label' => 'Eksportuj CSV',
        'help' => 'Pobierz wszystkie pasujące wydatki z uwzględnieniem bieżącego wyszukiwania, filtrów, grupowania i sortowania, ze wszystkich stron listy.',
        'columns' => [
            'accounting' => 'Sposób rozliczania',
            'id' => 'ID',
            'name' => 'Nazwa',
            'payer' => 'Opłacone przez',
            'amount' => 'Kwota podstawowa',
            'currency' => 'Waluta',
            'interval' => 'Interwał w miesiącach (0 = jednorazowo)',
            'start' => 'Pierwszy miesiąc',
            'end' => 'Ostatni miesiąc',
            'next' => 'Następny miesiąc płatności',
            'next_amount' => 'Kwota następnej płatności',
            'split' => 'Zasada podziału',
            'shares' => 'Uczestnicy i stałe udziały',
            'budget' => 'Budżet',
            'savings' => 'Cel oszczędnościowy',
            'prices' => 'Zaplanowane zmiany cen',
            'notes' => 'Notatki',
        ],
    ],

    'joint_account' => [
        'name' => 'Wspólne konto',
        'deposit' => 'Miesięczna składka na wspólne konto',
        'payer_help' => 'Wybierz osobę opłacającą rachunek lub wspólne konto. Wydatki opłacane ze wspólnego konta generują osobną miesięczną składkę dla każdej wybranej osoby. Wydatki opłacane prywatnie są rozliczane oddzielnie.',
        'help_title' => 'Przenoszenie wydatków na wspólne konto',
        'help_text' => 'Wybierz „Wspólne konto” w polu „Opłacone przez” dla rachunków pobieranych z tego konta. Miesięczny plan przelewów pokazuje składkę każdej osoby zgodnie z zasadą podziału danego rachunku. Wydatki prywatne pozostają rozliczane osobno. Opłaty za prowadzenie konta zapisuj jako zwykłe wydatki, podając kwotę, harmonogram i wybrany sposób podziału. Jeśli zmiana sposobu płatności następuje w określonym miesiącu, zakończ poprzedni wydatek w ostatnim miesiącu płatności prywatnej i utwórz jego odpowiednik od pierwszego miesiąca płatności ze wspólnego konta. Zachowaj pierwotny harmonogram w przypadku wydatków płatnych co kilka miesięcy. Zapisane rozliczenia miesięczne pozostają bez zmian. Pula oszczędnościowa nadal wymaga przypisania uczestnika jako właściciela konta.',
        'balance_help' => 'Składki na wspólne konto są rozliczane oddzielnie od rozliczeń prywatnych. Saldo prywatne = rachunki opłacone prywatnie + składka na wspólne konto − łączny udział w kosztach. Składki są jedynie planowane — rzeczywiste salda bankowe i wykonane przelewy nie są śledzone.',
    ],

    'help' => [
        'title' => 'Jak czytać zestawienie wydatków',
        'intro' => 'W tym miejscu zarządzasz wydatkami i zasadami ich podziału. Lista zawiera również pozycje z przeszłości i przyszłości. Zestawienie miesięczne pokazuje, które wydatki dotyczą danego miesiąca oraz kto powinien przelać pieniądze komu.',

        'payer_title' => 'Płatnik: Z czyjego konta opłacany jest rachunek?',
        'payer_text' => 'Płatnik to osoba, z której konta opłacany jest rachunek. Opłacenie czynszu nie oznacza, że dana osoba ponosi cały koszt samodzielnie. Osoby uczestniczące w podziale kosztów wybiera się osobno w polach „Podział” i „Osoby”.',

        'schedule_title' => 'Kwota, interwał i następna płatność',
        'schedule_text' => 'Kwota oznacza pełną wartość pojedynczego rachunku, a niekoniecznie kwotę miesięczną. Na przykład 120 EUR płatne co trzy miesiące jest uwzględniane jako 120 EUR w miesiącu płatności, a nie jako 40 EUR każdego miesiąca. Pola „Od” i „Do” określają okres obowiązywania. „Bezterminowo” oznacza brak miesiąca zakończenia. „Następna płatność” wskazuje kolejny miesiąc zgodny z harmonogramem, a nie potwierdzone obciążenie rachunku bankowego. Początkowo tabela grupuje pozycje według interwału. Grupy można zwijać.',

        'split_title' => 'Podział: Kto ponosi poszczególne koszty?',
        'split_text' => 'Zasada podziału dotyczy wybranych osób i kwoty, która pozostaje do pokrycia po uwzględnieniu zwrotów kosztów oraz środków z budżetu. Przykłady dla kwoty 100 EUR bez dodatkowego finansowania:',

        'examples' => [
            'percentage' => 'Ustal udziały samodzielnie. Przy udziale 60% jednej osoby i 40% drugiej ponoszą one odpowiednio 60 EUR i 40 EUR. Suma udziałów musi wynosić 100%.',
            'income' => 'Proporcje są obliczane na podstawie dochodów rozliczeniowych wybranych osób. Przy dochodach 3000 EUR i 2000 EUR udziały wynoszą odpowiednio 60 EUR i 40 EUR. Wyłączone wpływy, takie jak świadczenie na dziecko, nie zmieniają tych proporcji.',
            'equal' => 'Każda wybrana osoba ponosi taki sam koszt. Przy dwóch osobach każda pokrywa 50 EUR.',
            'personal' => 'Cały koszt ponosi dokładnie jedna wybrana osoba. Nie musi to być płatnik — przykładowo rachunek osobisty może zostać opłacony przez inną osobę w imieniu uczestnika.',
        ],

        'funding_title' => 'Budżety i zwroty kosztów: najpierw finansowanie, potem podział',
        'funding_text' => 'Budżet jest opcjonalny. Przypisanie opłat za żłobek i świadczenia na dziecko do tego samego budżetu powoduje, że dostępne środki są najpierw wykorzystywane na opłaty za żłobek. Dopiero pozostała do pokrycia kwota jest dzielona między uczestników. Bez przypisanego budżetu kwota pozostała po uwzględnieniu zwrotów jest rozdzielana zgodnie z wybraną zasadą podziału. Zwroty kosztów zapisuj w przychodach, wybierając rachunek w polu „Zwrot kosztów za”. Przykład: abonament kosztuje 20 EUR, a inny płatnik dokłada 4,99 EUR. Do podziału pozostaje 15,01 EUR. Zachowaj pełną kwotę rachunku, aby składka nie została odjęta dwukrotnie.',

        'settlement_title' => 'Udział w kosztach a kwota przelewu to dwie różne rzeczy',
        'settlement_text' => 'Zestawienie miesięczne uwzględnia zarówno udziały w kosztach, jak i rachunki, które zgodnie z harmonogramem masz opłacić. Na tej podstawie obliczane są rozliczenia między domownikami. Nie przelewaj swojego udziału w kosztach dodatkowo do wyliczonej kwoty rozliczenia. Osobno wykazywane są wyraźnie zaplanowane dopłaty i składki. Kwoty mają charakter planowany — rzeczywiste przelewy bankowe nie są oznaczane jako wykonane.',
    ],

    'prices' => [
        'title' => 'Zmiany cen od wybranego miesiąca',
        'add' => 'Dodaj zmianę ceny',
        'from' => 'Obowiązuje od miesiąca',
        'help' => 'Standardowa kwota pozostaje ceną pierwotną. W tym miejscu możesz dodać nowe ceny obowiązujące od wybranego miesiąca kalendarzowego. Każde wystąpienie wydatku wykorzystuje ostatnią obowiązującą cenę. Interwał płatności pozostaje bez zmian. Wcześniejsze miesiące zachowują swoje poprzednie ceny, a zapisane rozliczenia miesięczne pozostają niezmienione. Zmiany muszą mieścić się między miesiącem rozpoczęcia i zakończenia.',
        'next' => 'Następna płatność: :amount',
    ],

    'sections' => [
        'what' => 'Za co płacisz?',
        'what_desc' => 'Czego dotyczy wydatek i kto opłaca rachunek?',
        'schedule' => 'Ile i jak często?',
        'schedule_desc' => 'Kwota, częstotliwość i okres obowiązywania wydatku.',
        'split' => 'Kto ponosi koszty?',
        'split_desc' => 'Określ sposób podziału kwoty między uczestników.',
    ],

    'fields' => [
        'name' => 'Nazwa',
        'name_placeholder' => 'np. czynsz, prąd, Spotify',
        'name_hint' => 'Czego dotyczy wydatek? Wystarczy krótka nazwa, np. „Czynsz” lub „Internet”.',

        'payer' => 'Opłacone przez',
        'payer_hint' => 'Kto opłaca rachunek, czyli z czyjego konta wychodzą pieniądze? Przykładowo wybierz osobę, która wykonuje przelew za czynsz.',

        'split_mode' => 'Podział',
        'split_hint' => 'W jaki sposób dzielona jest kwota? Przykłady dla 100 EUR: Stałe udziały procentowe — samodzielnie ustalasz udziały, np. 60% i 40% dla dwóch uczestników. Według dochodów — osoba zarabiająca więcej płaci więcej: przy dochodach rozliczeniowych 3000 EUR i 2000 EUR udziały wynoszą 60 EUR i 40 EUR. Równy podział — po 50 EUR na osobę przy dwóch uczestnikach. Indywidualny — całość ponosi jeden wybrany uczestnik, np. w przypadku własnego abonamentu telefonicznego.',

        'shares' => 'Osoby',
        'add_person' => 'Dodaj kolejną osobę',
        'participant' => 'Uczestnik',
        'percentage' => 'Udział',
        'percentage_hint' => 'Udział tej osoby wyrażony w procentach, np. 60. Suma wszystkich udziałów musi wynosić dokładnie 100%.',

        'notes' => 'Notatki',
        'notes_hint' => 'Opcjonalnie, np. okres obowiązywania umowy, termin wypowiedzenia lub informacja, kto skonfigurował polecenie zapłaty.',
    ],

    'share_hints' => [
        'percentage' => 'Wybierz wszystkie osoby uczestniczące w kosztach i określ ich udziały procentowe. Łączna suma musi wynosić dokładnie 100%, np. 60% + 40%.',
        'income' => 'Wybierz wszystkie osoby uczestniczące w kosztach. Udziały zostaną automatycznie obliczone na podstawie dochodów — osoba zarabiająca więcej ponosi większą część kosztów.',
        'equal' => 'Wybierz wszystkie osoby uczestniczące w kosztach. Kwota zostanie rozdzielona między nie po równo.',
        'personal' => 'Cały koszt ponosi samodzielnie ta jedna osoba — płatnik jest ustawiany automatycznie.',
        'default' => 'Kto uczestniczy w podziale kosztów?',
    ],

    'modes' => [
        'percentage' => 'Stałe udziały procentowe',
        'income' => 'Proporcjonalnie do dochodów',
        'equal' => 'Równy podział',
        'personal' => 'Indywidualny (100%)',
    ],

    'table' => [
        'name' => 'Nazwa',
        'payer' => 'Płatnik',
        'amount' => 'Kwota',
        'next_billing' => 'Następna płatność',
        'split_mode' => 'Podział',
        'from' => 'Od',
        'until' => 'Do',
    ],

    'filters' => [
        'payer' => 'Płatnik',
        'split_mode' => 'Podział',
    ],

    'validation' => [
        'personal_one' => 'Wydatki indywidualne wymagają wskazania dokładnie jednego uczestnika.',
        'max_100' => 'Udział nie może przekraczać 100%.',
        'sum_100' => 'Suma udziałów musi wynosić dokładnie 100%.',
    ],
];
