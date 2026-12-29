<?php

/**
 * System settings page.
 */
return [
    'title' => 'Settings',
    'dashboard' => 'Monthly overview',
    'dashboard_open_month' => 'Open the next unsettled month by default',
    'dashboard_open_month_hint' => 'When opening the monthly overview without a selected month, start with the first open month from today. Consecutive closed months are skipped. Disable this to always start with the current calendar month. Manually selected months and bookmarks remain available.',
    'save' => 'Save',
    'avatars' => 'Avatars',
    'avatars_desc' => 'Show profile pictures based on the recorded e-mail address.',
    'gravatar' => 'Use Gravatar',
    'gravatar_hint' => 'When active, Gravatar images appear for the logged-in user at the top right and everywhere participants with an e-mail address are mentioned. The images are loaded from gravatar.com.',
    'gravatar_style' => 'Fallback style',
    'gravatar_style_hint' => 'Which picture Gravatar shows when no account image exists.',
    'gravatar_styles' => [
        'initials' => 'Initials',
        'identicon' => 'Identicon',
        'monsterid' => 'MonsterID',
        'wavatar' => 'Wavatar',
        'retro' => 'Retro',
        'robohash' => 'Robohash',
        'mp' => 'Mystery person',
        'blank' => 'Blank',
    ],
    'closing_mail' => 'Closing e-mail',
    'mail_body' => 'E-mail text',
    'mail_body_hint' => 'When a month is closed, all participants with an e-mail address receive the statement as a PDF and their payment plan by e-mail. Placeholders: {name} = participant name, {monat} = settlement month, {ueberweisungen} = list of the participant\'s payments.',
    'closing_reminders' => 'Closing reminders',
    'closing_reminder_enabled' => 'Remind administrators about open monthly plans',
    'closing_reminder_target' => 'Month to remind about',
    'closing_reminder_targets' => ['current' => 'Current calendar month (advance reminder)', 'previous' => 'Previous calendar month (retrospective reminder)'],
    'closing_reminder_day' => 'Day of the month',
    'closing_reminder_time' => 'Time',
    'closing_reminder_hint' => 'Disabled by default. Requires configured e-mail and a running Laravel scheduler (see README). Uses :timezone. Missing days fall on the last day of the month. Missed times are caught up during that calendar month. Closed months are skipped. Successful reminders are sent once per month and administrator e-mail address; failures retry after 15 minutes. Changing or disabling this schedule cancels pending retries.',
    'saved' => 'Settings saved.',
];
