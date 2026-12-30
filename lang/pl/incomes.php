<?php

/**
 * Zasób dochodów: formularz i tabela.
 */
return [
    'label' => 'Dochód',
    'plural' => 'Dochody',
    'help' => [
        'title' => 'Jak czytać zestawienie dochodów gospodarstwa domowego',
        'intro' => 'Ta lista zawiera wpływy wszystkich osób w gospodarstwie domowym, a nie tylko pieniądze otrzymywane przez Ciebie. Pole „Odbiorca” wskazuje osobę, która przechowuje środki na potrzeby rozliczenia.',
        'recipient_title' => 'Odbiorca to nie nadawca',
        'recipient_text' => 'W przypadku wynagrodzenia netto przypisana osoba otrzymuje to wynagrodzenie. Wpis nie oznacza przelewu między uczestnikami. Możesz uwzględnić pierwotne źródło środków w nazwie, na przykład „Wynagrodzenie od pracodawcy” lub „Przekazane dofinansowanie opieki nad dzieckiem”.',
        'forwarding_title' => 'Zapisuj przekazane już pieniądze tylko raz',
        'forwarding_text' => 'Jeśli dofinansowanie opieki nad dzieckiem jest przekazywane innemu uczestnikowi, zapisz wpływ tylko raz — u jego ostatecznego odbiorcy. Jako płatnika wskaż osobę przekazującą pieniądze. Dofinansowanie nie może być jednocześnie uwzględniane w dochodzie tej osoby przy podziale kosztów. Włącz opcję planu przelewów, jeśli przekazana płatność ma być w nim widoczna. Pozostaw ją wyłączoną, jeśli jest rozliczana osobno.',
        'payments_title' => 'Płatnik i odbiorca w planie przelewów',
        'payments_text' => 'W przypadku przekazywanych pieniędzy jako płatnika wybierz osobę przekazującą środki, a jako odbiorcę osobę, która z nich skorzysta. W przypadku wpłaty spoza gospodarstwa domowego wpisz płatnika zewnętrznego. Włącz opcję „Pokaż tę płatność również w planie przelewów”, aby zaplanować te kwoty razem z rozliczeniem gospodarstwa domowego. W obliczeniach nadal są to te same wpływy i nigdy nie są liczone dwukrotnie.',
        'allocation_title' => 'Rozróżniaj wynagrodzenie, budżety i zwroty kosztów',
        'allocation_text' => 'Opcja „Uwzględnij przy obliczaniu dochodu do podziału kosztów” określa proporcję podziału zależną od dochodów. Przypisz świadczenie na dziecko i dofinansowanie opieki do tego samego budżetu dziecka, pozostawiając tę opcję wyłączoną. Powiązane wydatki również przypisz do tego budżetu. W przypadku składki na Netflix wyłącz tę opcję i wybierz rachunek za Netflix w polu „Zwrot kosztów za”. Tylko niepokryte koszty są dzielone zgodnie z wybraną regułą.',
    ],
    'fields' => [
        'name' => 'Nazwa',
        'name_placeholder' => 'Wynagrodzenie netto',
        'participant' => 'Odbiorca',
        'participant_hint' => 'Kto powinien otrzymać i wykorzystać te pieniądze w planie miesięcznym? Przekazywaną płatność zapisuj tylko raz, u jej ostatecznego odbiorcy. W razie potrzeby określ płatnika i uwzględnij płatność w planie przelewów.',
    ],
    'table' => [
        'name' => 'Nazwa',
        'participant' => 'Odbiorca',
        'amount' => 'Kwota',
        'from' => 'Od',
        'until' => 'Do',
        'interval' => 'Interwał',
    ],
];
