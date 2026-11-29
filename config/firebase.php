<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Path file Service Account JSON Firebase (relatif dari root proyek atau absolut)
    |--------------------------------------------------------------------------
    */
    'credentials' => env('FIREBASE_CREDENTIALS', 'storage/app/firebase/service-account.json'),

    /*
    |--------------------------------------------------------------------------
    | Role pengguna yang diizinkan menerima push notification mobile
    |--------------------------------------------------------------------------
    */
    'push_enabled_roles' => ['siswa'],
];
