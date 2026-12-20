<?php
// Kopiera till config.php och fyll i. config.php ska aldrig checkas in.
return [
    'db_dsn'  => 'mysql:host=127.0.0.1;port=3307;dbname=vinkallare;charset=utf8mb4',
    'db_user' => 'vin',
    'db_pass' => 'vin',

    // Nyckel från console.anthropic.com. Tomt = AI-funktionerna stängs av.
    'anthropic_key' => '',

    // Skapa med: php bin/hash-password.php
    // Tomt = ingen inloggning, tillåts bara från localhost.
    'password_hash' => '',
];
