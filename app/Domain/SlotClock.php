<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Converte instante UTC em quarto de hora e só fala hora local na borda.
 *
 * @phpstan-type Period array{id: int, name: string, weekday: int, opens_at: int, closes_at: int, last_seating_minutes: int}
 */
final readonly class SlotClock
{
    public const int SLOT_SECONDS = 900;

    private DateTimeZone $timezone;

    public function __construct(string $timezone)
    {
        $this->timezone = new DateTimeZone($timezone);
    }

    public static function slotAt(int $timestamp): int
    {
        return intdiv($timestamp, self::SLOT_SECONDS);
    }

    public static function slotsFor(int $minutes): int
    {
        return (int) ceil($minutes * 60 / self::SLOT_SECONDS);
    }

    public function timeLabel(int $slot): string
    {
        return $this->instantLabel($slot * self::SLOT_SECONDS);
    }

    /**
     * Na noite em que o relógio volta, a mesma hora acontece duas vezes. As duas levam a diferença escrita.
     */
    public function instantLabel(int $instant): string
    {
        $label = $this->local($instant)->format('H:i');

        foreach ($this->timezone->getTransitions($instant - 7200, $instant + 7200) ?: [] as $index => $transition) {
            if ($index === 0) {
                $offset = $transition['offset'];

                continue;
            }

            $repeated = ($offset ?? 0) - $transition['offset'];
            $offset = $transition['offset'];
            if ($instant >= $transition['ts'] - $repeated && $instant < $transition['ts']) {
                return "{$label} (antes de o relógio voltar)";
            }
            if ($instant >= $transition['ts'] && $instant < $transition['ts'] + $repeated) {
                return "{$label} (depois de o relógio voltar)";
            }
        }

        return $label;
    }

    public function localDate(int $timestamp): string
    {
        return $this->local($timestamp)->format('Y-m-d');
    }

    public function dateAfter(string $date, int $days): string
    {
        return $this->midnight($date)->modify("{$days} days")->format('Y-m-d');
    }

    public function startOfDay(string $date): int
    {
        return $this->midnight($date)->getTimestamp();
    }

    /**
     * Instantes de abertura e fechamento do turno que abre em $businessDate. Fechar na mesma hora em que
     * abre, ou antes, quer dizer dia seguinte. Nulo quando o turno não abre nesse dia da semana.
     *
     * @param  Period  $period
     * @return array{opens: int, closes: int}|null
     */
    public function window(array $period, string $businessDate): ?array
    {
        $midnight = $this->midnight($businessDate);
        if ((int) $midnight->format('w') !== $period['weekday']) {
            return null;
        }

        $closingDay = $period['closes_at'] <= $period['opens_at'] ? $midnight->modify('+1 day') : $midnight;

        return [
            'opens' => $midnight->setTime(0, $period['opens_at'])->getTimestamp(),
            'closes' => $closingDay->setTime(0, $period['closes_at'])->getTimestamp(),
        ];
    }

    /**
     * Dia de serviço de um instante: a data em que abriu o turno ainda aberto, ou a data local.
     *
     * @param  list<Period>  $periods
     */
    public function businessDate(int $timestamp, array $periods): string
    {
        $today = $this->localDate($timestamp);
        $yesterday = $this->dateAfter($today, -1);

        foreach ($periods as $period) {
            $window = $this->window($period, $yesterday);
            if (! is_null($window) && $window['opens'] <= $timestamp && $timestamp < $window['closes']) {
                return $yesterday;
            }
        }

        return $today;
    }

    private function midnight(string $date): DateTimeImmutable
    {
        return new DateTimeImmutable("{$date} 00:00:00", $this->timezone);
    }

    private function local(int $timestamp): DateTimeImmutable
    {
        return new DateTimeImmutable("@{$timestamp}")->setTimezone($this->timezone);
    }
}
