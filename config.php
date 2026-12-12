<?php
// config.php - Konfigurasi aplikasi
return [
    'mikrotik' => [
        1 => [
            'host' => 'us-3.hostddns.us',
            'port' => 17409,
            'user' => 'gem1234',
            'pass' => 'gem1234',
            'name' => 'MikroTik 1 (us-3.hostddns.us:17409)'
        ],
        2 => [
            'host' => 'us-3.hostddns.us',
            'port' => 17690,
            'user' => 'admin',
            'pass' => 'gem1234',
            'name' => 'MikroTik 2 (us-3.hostddns.us:17690)'
        ]
    ],
    'fonnte' => [
        'token' => '2yxqRu9CGxXmuXCLvyNu',
        'api_url' => 'https://api.fonnte.com/send',
        'target' => '08155939416',
        'country_code' => '62'
    ],
    'poll_interval_ms' => 30000,
    'state_file' => __DIR__ . '/storage/wa_state.json'
];