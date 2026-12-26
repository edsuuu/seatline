<?php

declare(strict_types=1);

return [
    // Congela o relógio nos testes. Ignorado em produção.
    'fake_now' => env('SEATLINE_FAKE_NOW'),

    // Senha do acesso de exemplo. Vazia: o semeador gera uma e imprime.
    'demo_password' => env('SEATLINE_DEMO_PASSWORD'),

    'limits' => [
        'login_per_minute' => (int) env('SEATLINE_LOGIN_PER_MINUTE', 5),
        'wrong_link_per_hour' => (int) env('SEATLINE_WRONG_LINK_PER_HOUR', 20),
    ],
];
