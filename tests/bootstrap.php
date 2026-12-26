<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

// Chave descartável por execução: nenhuma chave fica no repositório. Os processos da corrida herdam esta.
if (getenv('APP_KEY') === false) {
    $key = 'base64:'.base64_encode(random_bytes(32));
    putenv("APP_KEY={$key}");
    $_ENV['APP_KEY'] = $_SERVER['APP_KEY'] = $key;
}

// O PHP ignora a variável TZ. Aplicada aqui, a suíte prova que o fuso do processo não muda o resultado.
date_default_timezone_set(getenv('TZ') ?: 'UTC');
