<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * An academic year, from 1 September to 31 August, written "2026-2027".
 */
final readonly class AnneeUniversitaire
{
    private const MIN_YEAR = 1900;

    private const MAX_YEAR = 2100;

    public function __construct(public int $debut) {}

    public static function current(?CarbonInterface $today = null): self
    {
        $today ??= now();

        return new self($today->month >= 9 ? $today->year : $today->year - 1);
    }

    public static function fromLabel(string $label): ?self
    {
        if (! preg_match('/^(\d{4})-(\d{4})$/', $label, $match)) {
            return null;
        }

        $debut = (int) $match[1];
        if ((int) $match[2] !== $debut + 1 || $debut < self::MIN_YEAR || $debut > self::MAX_YEAR) {
            return null;
        }

        return new self($debut);
    }

    public function label(): string
    {
        return sprintf('%04d-%04d', $this->debut, $this->debut + 1);
    }

    public function start(): string
    {
        return sprintf('%04d-09-01', $this->debut);
    }

    public function end(): string
    {
        return sprintf('%04d-08-31', $this->debut + 1);
    }

    /**
     * The twelve months of the year, from September to August, as "YYYY-MM".
     *
     * @return list<string>
     */
    public function months(): array
    {
        $months = [];
        for ($i = 0; $i < 12; $i++) {
            $month = ($i + 8) % 12 + 1;
            $months[] = sprintf('%04d-%02d', $month >= 9 ? $this->debut : $this->debut + 1, $month);
        }

        return $months;
    }
}
