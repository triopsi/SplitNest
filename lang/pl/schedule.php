<?php

/**
 * Wspólne pola harmonogramu (kwota, częstotliwość, pierwszy i ostatni miesiąc)
 * używane w formularzach wydatków i dochodów oraz odpowiadające im etykiety tabeli.
 */
return [
    'monthly_distribution' => 'Rozłożenie na miesiące',
    'accounting' => 'Sposób rozliczania',
    'on_due_date' => 'W miesiącu płatności',
    'distribution_help' => 'Opcjonalne dla okresów dłuższych niż jeden miesiąc: rozłóż rachunek na wszystkie aktywne miesiące na potrzeby budżetów i przelewów rozliczeniowych (np. 600 EUR rocznie = 50 EUR miesięcznie). Rzeczywista kwota rachunku pozostaje bez zmian. Płatnik musi odłożyć lub wyłożyć te środki. Pozostałe centy są przypisywane do pierwszych miesięcy każdego cyklu; zmiany cen obowiązują od wskazanego miesiąca. Ostatni miesiąc kończy rozkładanie kwoty bez dodatkowej płatności wyrównawczej.',
    'distribution_recurring_only' => 'Rozłożenie na miesiące wymaga cyklicznego okresu dłuższego niż jeden miesiąc.',
    'distribution_summary' => 'Rozłożenie na miesiące · Rachunek: :amount co :count miesięcy · Rzeczywista płatność w tym miesiącu: :due',
    'amount' => 'Kwota w euro',
    'amount_hint' => 'Kwota pojedynczej płatności, np. 89.99 lub 1701.00. Dozwolony jest przecinek lub kropka, ale bez separatorów tysięcy.',
    'interval' => 'Częstotliwość',
    'interval_hint' => 'Jak często przypada płatność? „Co miesiąc” dla cyklicznych pozycji, takich jak czynsz, „Co rok” np. dla rocznego rozliczenia, „Jednorazowo” dla pojedynczej płatności.',
    'intervals' => [
        'one_off' => 'Jednorazowo',
        'monthly' => 'Co miesiąc',
        'every_3' => 'Co 3 miesiące',
        'every_4' => 'Co 4 miesiące',
        'half_yearly' => 'Co pół roku',
        'yearly' => 'Co rok',
    ],
    'start' => 'Pierwszy miesiąc',
    'start_hint' => 'Od tego miesiąca wpis jest uwzględniany w rozliczeniu, np. 2026-11.',
    'end' => 'Ostatni miesiąc (opcjonalnie)',
    'end_hint' => 'Ten miesiąc jest jeszcze uwzględniany. Pozostaw puste, jeśli wpis ma obowiązywać bezterminowo. Wskazówka: gdy kwota wzrośnie, zakończ tutaj stary wpis i utwórz nowy, rozpoczynający się od kolejnego miesiąca.',
    'every_x_months' => 'Co :count miesięcy',
    'one_off' => 'Jednorazowo',
    'unlimited' => 'Bezterminowo',
];
