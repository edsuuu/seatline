<?php

declare(strict_types=1);

return [
    // Congela o relógio nos testes. Ignorado em produção.
    'fake_now' => env('SEATLINE_FAKE_NOW'),

    // Faz o relógio partir desta hora e andar dali, para a casa de exemplo estar no meio do jantar. Ignorado em produção.
    'demo_start' => env('SEATLINE_DEMO_START'),

    // Senha do acesso de exemplo. Vazia: o semeador gera uma e imprime.
    'demo_password' => env('SEATLINE_DEMO_PASSWORD'),

    'limits' => [
        'login_per_minute' => (int) env('SEATLINE_LOGIN_PER_MINUTE', 5),
        'wrong_link_per_hour' => (int) env('SEATLINE_WRONG_LINK_PER_HOUR', 20),
        'booking_per_hour' => (int) env('SEATLINE_BOOKING_PER_HOUR', 30),
        'join_per_hour_address' => (int) env('SEATLINE_JOIN_PER_HOUR_ADDRESS', 120),
        'join_per_hour_session' => (int) env('SEATLINE_JOIN_PER_HOUR_SESSION', 3),
    ],
];
