<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Segredo do link do cliente: o hash serve à busca e a cifra remonta o link. Em claro ele não vai ao banco.
 */
trait HasLinkToken
{
    public static function findByToken(string $token): ?self
    {
        return self::query()->where('token_hash', hash('sha256', $token))->first();
    }

    /**
     * @return array{token_hash: string, token_encrypted: string}
     */
    public static function newToken(): array
    {
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');

        return ['token_hash' => hash('sha256', $token), 'token_encrypted' => $token];
    }
}
