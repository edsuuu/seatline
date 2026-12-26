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
        return $this->local($slot * self::SLOT_SECONDS)->format('H:i');
    }

    public function localDate(int $timestamp): string
    {
        return $this->local($timestamp)->format('Y-m-d');
    }

    public function dateAfter(string $date, int $days): string
    {
        return $this->midnight($date)->modify("{$days} days")->format('Y-m-d');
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
