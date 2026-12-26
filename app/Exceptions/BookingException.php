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

    public static function tableTaken(): self
    {
        return new self('A mesa acabou de ser ocupada. Escolha outra.');
    }

    public static function tableReservedAt(string $label, string $startsAt): self
    {
        return new self("Mesa {$label} tem reserva às {$startsAt}, antes de a permanência terminar.");
    }

    public static function unitUnavailable(): self
    {
        return new self('Esta mesa ou junção não está em uso. Escolha outra.');
    }

    public static function partyDoesNotFit(string $label, int $maximum): self
    {
        return new self("Mesa {$label} recebe até {$maximum} pessoas. Mova para uma maior.");
    }

    public static function noUnitForParty(int $partySize): self
    {
        return new self("A casa não tem mesa para {$partySize} pessoas. Fale com a recepção.");
    }

    public static function emptyParty(): self
    {
        return new self('Diga quantas pessoas vêm.');
    }

    public static function contactLimit(int $maximum): self
    {
        return new self("Este contato já tem {$maximum} reservas marcadas, o máximo pelo link. Cancele uma ou fale com a casa.");
    }

    public static function tooManyAttempts(int $minutes): self
    {
        return new self("Muitas tentativas. Tente de novo em {$minutes} min ou fale com a casa.");
    }

    public static function cancelTooLate(int $minutes, ?string $phone): self
    {
        $contact = is_null($phone) ? 'Fale com a casa.' : "Ligue para a casa: {$phone}.";

        return new self("O cancelamento pelo link vai até {$minutes} min antes do horário. {$contact}");
    }

    public static function reservationOver(): self
    {
        return new self('O tempo desta reserva já passou. Sente o grupo como sem reserva.');
    }

    public static function notLateYet(string $startsAt): self
    {
        return new self("A reserva é às {$startsAt}. Antes disso, cancele em vez de marcar falta.");
    }

    public static function calledFromWaitlist(): self
    {
        return new self('Este grupo foi chamado da fila. Use a fila para sentar ou desfazer a chamada.');
    }

    public static function entryChanged(): self
    {
        return new self('Este grupo já não está neste ponto da fila. Confira o estado atual.');
    }

    public static function invalidClosure(): self
    {
        return new self('O fim do bloqueio não pode ser antes do começo.');
    }

    public static function periodOverlaps(string $name, string $weekday): self
    {
        return new self("Este horário bate com o turno {$name} de {$weekday}. Mude um dos dois.");
    }

    public static function periodTooShort(): self
    {
        return new self('A última reserva precisa entrar depois de o turno abrir. Diminua os minutos antes do fechamento.');
    }

    public static function tableLabelTaken(string $label): self
    {
        return new self("Já existe a mesa {$label}. Dê outro nome.");
    }

    public static function tableInUse(): self
    {
        return new self('Esta mesa tem reserva, grupo sentado ou junção. Tire de uso em vez de apagar.');
    }

    public static function joinSize(int $maximum): self
    {
        return new self("Escolha de 2 a {$maximum} mesas para juntar.");
    }

    public static function floorChanged(): self
    {
        return new self('A planta mudou enquanto a tela estava aberta. Confira e tente de novo.');
    }

    public static function failed(): self
    {
        return new self('Não foi possível salvar agora. Tente de novo em instantes.');
    }
}
