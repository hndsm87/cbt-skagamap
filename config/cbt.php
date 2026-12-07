<?php

return [
    'skagamap_base_url' => rtrim((string) env('SKAGAMAP_BASE_URL', 'http://skagamap.test'), '/'),

    'skagamap_staff_sso_path' => '/'.ltrim((string) env('SKAGAMAP_STAFF_SSO_PATH', '/exam/cbt-sso'), '/'),

    'sso_secret' => (string) env('CBT_SSO_SECRET', ''),

    'api_key' => (string) env('CBT_API_KEY', ''),

    'sso_ttl' => (int) env('CBT_SSO_TTL', 120),

    'http_timeout' => (int) env('CBT_HTTP_TIMEOUT', 15),

    'staff_roles' => [
        'superadmin',
        'admin',
        'panitia_ujian',
        'operator_ujian',
        'guru',
        'guru_umum',
        'guru_produktif',
        'guru_bk',
        'wali_kelas',
        'kepala_bengkel',
        'ketua_jurusan',
        'wakakur',
        'waka_kesiswaan',
        'waka_humas',
        'waka_sarpras',
        'kepala_sekolah',
        'tata_usaha',
    ],

    'teacher_roles' => [
        'guru',
        'guru_umum',
        'guru_produktif',
        'guru_bk',
        'wali_kelas',
        'kepala_bengkel',
        'ketua_jurusan',
        'wakakur',
        'waka_kesiswaan',
        'waka_humas',
        'waka_sarpras',
        'kepala_sekolah',
    ],
];
