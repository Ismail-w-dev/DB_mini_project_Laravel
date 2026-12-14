<?php

namespace App\Services;

/**
 * What a user may see on the dashboard.
 *
 * clubIds is null for staff, who see every club, and the list of clubs otherwise.
 */
final readonly class DashboardScope
{
    public const GLOBAL = 'global';

    public const PARRAIN = 'parrain';

    public const BUREAU = 'bureau';

    public const ETUDIANT = 'etudiant';

    /**
     * @param  list<int>|null  $clubIds
     * @param  list<array{id: int, nom: string, fonction: string|null}>  $clubs
     */
    public function __construct(
        public string $type,
        public ?array $clubIds = null,
        public array $clubs = [],
    ) {}

    public function isGlobal(): bool
    {
        return $this->type === self::GLOBAL;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return ['type' => $this->type, 'clubs' => $this->clubs];
    }
}
