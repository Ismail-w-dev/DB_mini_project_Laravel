<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * An academic year, from 1 September to 31 August, written "2026-2027".
 */
final readonly class AnneeUniversitaire
{
    public function __construct(public int $debut) {}

    public static function current(?CarbonInterface $today = null): self
    {
        $today ??= now();

        return new self($today->month >= 9 ? $today->year : $today->year - 1);
    }

    public static function fromLabel(string $label): ?self
    {
        if (! preg_match('/^(\d{4})-(\d{4})$/', $label, $match) || (int) $match[2] !== (int) $match[1] + 1) {
            return null;
        }

        return new self((int) $match[1]);
    }

    public function label(): string
    {
        return $this->debut.'-'.($this->debut + 1);
    }

    public function start(): string
    {
        return $this->debut.'-09-01';
    }

    public function end(): string
    {
        return ($this->debut + 1).'-08-31';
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
