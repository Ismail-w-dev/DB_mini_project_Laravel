<?php

namespace App\Services\Clubs;

use App\Models\User;
use App\Services\Administration\CommunicationService;
use App\Support\AdminRoles;
use App\Support\DbSchema;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ArchivageClubs
{
    public const MOIS = 3;

    private const CLE = 'clubs:archivage';

    public function __construct(
        private Succession $succession,
        private CommunicationService $communications,
    ) {}

    public function passerSiBesoin(): void
    {
        if (DB::getDefaultConnection() !== 'standby' && Succession::active() && Cache::store('file')->add(self::CLE, true, now()->addDay())) {
            $this->passer();
        }
    }

    /**
     * @param  list<string>  $noms
     */
    private function annoncer(array $noms): void
    {
        $destinataires = User::query()->where('role', User::ROLE_ADMINISTRATION)->whereNotNull('email_verified_at')->get()
            ->filter(static fn (User $user): bool => AdminRoles::canManageClubs($user))
            ->values();
        if ($noms === [] || $destinataires->isEmpty()) {
            return;
        }

        $this->communications->notifyUsers(
            sender: $destinataires->first(),
            recipients: $destinataires,
            audienceType: 'role',
            audienceTarget: User::ROLE_ADMINISTRATION,
            audienceLabel: static fn (): string => __('Administration'),
            category: 'information',
            subject: static fn (): string => __('Clubs archivés automatiquement'),
            body: static fn (): string => __("Ces clubs étaient vides depuis plus de :mois mois et ont été archivés :\n:clubs\n\nVous pouvez les restaurer depuis « Renouvellement des bureaux ».", [
                'mois' => self::MOIS,
                'clubs' => '- '.implode("\n- ", $noms),
            ]),
            senderName: 'Vie étudiante ENSET',
        );
    }

    /**
     * @return list<string>
     */
    public function passer(): array
    {
        $archives = DB::transaction(function (): array {
            $clubs = DB::table('club as c')
                ->leftJoin('club_suivis as s', 's.club_id', '=', 'c.id_club')
                ->whereNull('s.archive_le')
                ->get(['c.id_club', 'c.nom', 's.vide_depuis']);
            $occupes = $this->occupes($clubs->pluck('id_club')->map(static fn ($id): int => (int) $id)->all());
            $limite = now()->subMonthsNoOverflow(self::MOIS);
            $archives = [];

            foreach ($clubs as $club) {
                $id = (int) $club->id_club;
                if (isset($occupes[$id])) {
                    if ($club->vide_depuis !== null) {
                        DB::table('club_suivis')->where('club_id', $id)->update(['vide_depuis' => null]);
                    }
                } elseif ($club->vide_depuis === null) {
                    DB::table('club_suivis')->updateOrInsert(['club_id' => $id], ['vide_depuis' => now()]);
                } elseif (CarbonImmutable::parse($club->vide_depuis)->lte($limite)) {
                    DB::table('club_suivis')->where('club_id', $id)->update(['archive_le' => now()]);
                    $archives[] = (string) $club->nom;
                }
            }

            return $archives;
        });
        $this->annoncer($archives);

        return $archives;
    }

    /**
     * @param  list<int>  $clubIds
     * @return array<int, true>
     */
    private function occupes(array $clubIds): array
    {
        $ids = DB::table('adherer')->distinct()->pluck('id_club')
            ->merge(DB::table('bureau as b')->join('appartenir as ap', 'ap.id_bureau', '=', 'b.id_bureau')->where('b.statut_mandat', 'actif')->distinct()->pluck('b.id_club'))
            ->merge(DB::table('club_roles')->where('role', Succession::VOLONTAIRE)->distinct()->pluck('club_id'))
            ->merge(array_keys($this->succession->enCharge($clubIds)));
        if (DbSchema::hasTable('club_pending_members')) {
            $ids = $ids->merge(DB::table('club_pending_members')->distinct()->pluck('club_id'));
        }

        return array_fill_keys($ids->map(static fn ($id): int => (int) $id)->unique()->all(), true);
    }
}
