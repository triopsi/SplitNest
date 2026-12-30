<?php

/**
 * Zarządzanie użytkownikami, zaproszenia e-mail, rejestracja przy pierwszym uruchomieniu
 * oraz polecenia konsolowe splitnest:user.
 */
return [
    'label' => 'Użytkownik',
    'plural' => 'Użytkownicy',
    'menu' => 'Użytkownicy',
    'edit_profile' => 'Edytuj profil',
    'profile' => [
        'account' => 'Konto',
    ],
    'or' => 'LUB',
    'fields' => [
        'name' => 'Imię i nazwisko',
        'email' => 'Adres e-mail',
        'password' => 'Hasło',
        'password_hint' => 'Co najmniej 12 znaków. Podczas edycji pozostaw puste, aby zachować obecne hasło.',
        'is_admin' => 'Administrator',
        'is_admin_hint' => 'Tylko administratorzy mogą się logować i zarządzać gospodarstwem domowym.',
    ],
    'table' => [
        'name' => 'Imię i nazwisko',
        'email' => 'Adres e-mail',
        'admin' => 'Administrator',
        'created' => 'Utworzono',
    ],
    'invite' => [
        'action' => 'Zaproś przez e-mail',
        'success' => 'Zaproszenie zostało wysłane. Link jest ważny przez :hours godz.',
        'error' => 'Nie można wysłać zaproszenia',
        'account_exists' => 'Konto dla tego adresu e-mail już istnieje.',
    ],
    'first_run' => [
        'title' => 'Konfiguracja początkowa',
        'heading' => 'Utwórz pierwszego administratora',
        'done' => 'Konfiguracja początkowa została już zakończona.',
        'password_hint' => 'Co najmniej 12 znaków.',
    ],
    'invitation' => [
        'title' => 'Akceptacja zaproszenia',
        'heading' => 'Utwórz konto gospodarstwa domowego',
        'email_hint' => 'Zaproszenie zostało wysłane na ten adres e-mail.',
        'invalid' => 'To zaproszenie jest nieprawidłowe, wygasło lub zostało już wykorzystane.',
        'password_hint' => 'Co najmniej 12 znaków.',
    ],
    'command' => [
        'description' => 'Tworzy konto administratora gospodarstwa domowego (hasło jest wprowadzane w ukryciu).',
        'name_option' => 'Nazwa wyświetlana',
        'email' => 'Adres e-mail',
        'name' => 'Imię i nazwisko',
        'password' => 'Hasło (co najmniej 12 znaków)',
        'password_repeat' => 'Powtórz hasło',
        'success' => 'Utworzono dane logowania dla :email. Ten użytkownik może zarządzać całym gospodarstwem domowym.',
    ],
    'list_command' => [
        'empty' => 'Nie znaleziono pasujących użytkowników. Utwórz konto administratora za pomocą polecenia splitnest:user.',
        'yes' => 'Tak',
        'no' => 'Nie',
    ],
    'edit_command' => [
        'not_found' => 'Nie znaleziono użytkownika :user. Uruchom splitnest:users, aby wyświetlić listę kont.',
        'conflicting_roles' => 'Użyj --admin albo --no-admin, ale nie obu opcji jednocześnie.',
        'interaction_required' => 'Do wprowadzania hasła lub edycji bez opcji wymagany jest terminal interaktywny. Nie używaj --no-interaction.',
        'optional_password' => 'Nowe hasło (co najmniej 12 znaków; pozostaw puste, aby zachować obecne hasło)',
        'admin_question' => 'Czy ten użytkownik może zarządzać gospodarstwem domowym?',
        'last_admin' => 'Ostatni administrator musi zachować uprawnienia administratora. Najpierw nadaj je innemu użytkownikowi.',
        'success' => 'Użytkownik #:id (:email) został zaktualizowany.',
    ],
    'passkeys' => [
        'heading' => 'Klucze dostępu',
        'description' => 'Loguj się bez hasła: utwórz klucz dostępu za pomocą menedżera haseł lub urządzenia (np. 1Password, Pęk kluczy iCloud, Windows Hello). Możesz zarejestrować kilka kluczy dostępu i usuwać je tutaj.',
        'default_names' => [
            'windows' => 'Komputer z Windows',
            'mac' => 'Mac',
            'iphone' => 'iPhone',
            'ipad' => 'iPad',
            'android' => 'Urządzenie z Androidem',
            'linux' => 'Komputer z Linuxem',
            'fallback' => 'To urządzenie',
        ],
    ],
];
