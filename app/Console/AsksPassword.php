<?php

declare(strict_types=1);

namespace App\Console;

trait AsksPassword
{
    private const int MINIMUM_PASSWORD = 12;

    // Digitada e escondida: nunca vem por argumento, que fica no histórico do terminal.
    private function askPassword(): ?string
    {
        $password = (string) $this->secret('Senha (mínimo de '.self::MINIMUM_PASSWORD.' caracteres)');
        if (mb_strlen($password) < self::MINIMUM_PASSWORD) {
            $this->error('A senha precisa de pelo menos '.self::MINIMUM_PASSWORD.' caracteres.');

            return null;
        }

        if ($password !== (string) $this->secret('Repita a senha')) {
            $this->error('As senhas não são iguais.');

            return null;
        }

        return $password;
    }
}
