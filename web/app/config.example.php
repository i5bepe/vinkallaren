<?php
// Kopiera till config.php och fyll i. config.php ska aldrig checkas in.
return [
    'db_dsn'  => 'mysql:host=127.0.0.1;port=3307;dbname=vinkallare;charset=utf8mb4',
    'db_user' => 'vin',
    'db_pass' => 'vin',

    // AI går via Requesty (requesty.ai). Tom nyckel = AI-funktionerna stängs av.
    'requesty_key' => '',
    // Modell, skriven som hos Requesty. Lista: php bin/models.php
    'ai_model' => 'anthropic/claude-opus-5-5',
    // Valfritt: hur mycket modellen ska resonera (low, medium, high). Tomt = modellens förval.
    'ai_effort' => '',
    // Valfritt: 'https://router.eu.requesty.ai/v1' för behandling inom EU.
    'ai_base_url' => '',

    // Skapa med: php bin/hash-password.php
    // Tomt = ingen inloggning, tillåts bara från localhost.
    'password_hash' => '',
];
