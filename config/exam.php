<?php

return [
    'enforce_browser_check' => filter_var(env('ENFORCE_EXAM_BROWSER_CHECK', true), FILTER_VALIDATE_BOOLEAN),

    'kiosk_user_agent' => env('EXAM_KIOSK_USER_AGENT', 'SkagaExamKiosk'),

    'seb_user_agent' => env('EXAM_SEB_USER_AGENT', 'SEB'),

    'kiosk_package_id' => env('EXAM_KIOSK_PACKAGE_ID', ''),

    'allowed_packages' => [
        'com.rdevsmartdigital.newexambrordev',
        'com.rdeveloper.smkn3tanahgrogot',
        'com.rdeveloper.smkn3tgt',
        'com.rdeveloper.skagatgtexam',
        'com.skagatgt.exam',
    ],
];
