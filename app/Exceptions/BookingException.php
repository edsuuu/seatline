<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * Recusa prevista. A mensagem vai para a tela como está.
 */
final class BookingException extends RuntimeException
{
    public static function venueNotOpen(): self
    {
        return new self('Esta casa ainda não abriu reservas.');
    }

    public static function invalidParty(int $maximum): self
    {
        return new self("Pelo link, a reserva vai de 1 a {$maximum} pessoas. Para um grupo maior, fale com a casa.");
    }

    public static function startNotOffered(): self
    {
        return new self('Este horário não está disponível. Escolha outro.');
    }

    public static function noTableAvailable(): self
    {
        return new self('Este horário acabou de lotar. Escolha outro.');
    }

    public static function reservationChanged(): self
    {
        return new self('Esta reserva mudou enquanto a tela estava aberta. Confira o estado atual.');
    }

    public static function otherDay(): self
    {
        return new self('Esta reserva é de outro dia.');
    }

    public static function tableStillSeated(string $label): self
    {
        return new self("Mesa {$label} ainda ocupada: libere ou mova.");
    }

    public static function tableHeldBefore(string $label, string $startsAt): self
    {
        return new self("Mesa {$label} tem outra reserva antes das {$startsAt}. Espere ou mova.");
    }

    public static function failed(): self
    {
        return new self('Não foi possível salvar agora. Tente de novo em instantes.');
    }
}
