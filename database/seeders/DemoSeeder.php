<?php

namespace Database\Seeders;

use App\Enums\StatutActivite;
use App\Enums\StatutReservation;
use App\Models\User;
use App\Support\AdminRoles;
use App\Support\AnneeUniversitaire;
use App\Support\DbSchema;
use App\Support\Niveaux;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Realistic demo data for the dashboard: 6 clubs, 60 students, 2 academic years of activities,
 * bookings, decisions and documents. Dates are relative to today, so the dashboard always has
 * past and upcoming activities.
 *
 *   php artisan db:seed --class=DemoSeeder
 *
 * Demo accounts (password Enset2026!): directeur@, vie.etudiante@ (Pr. Nezha Benmousa),
 * formation@, secretaire.generale@, service.financier@, partenariat@, recherche@,
 * administration@, parrain@, president@ and etudiant@demo.enset.test. The .test domain cannot receive mail.
 */
class DemoSeeder extends Seeder
{
    public const PASSWORD = 'Enset2026!';

    private const DOMAIN = 'demo.enset.test';

    private const CLUBS = [
        ['nom' => 'Club Informatique', 'categorie' => 'Scientifique', 'creation' => '2012-10-04', 'espaces' => ['LABO-INFO-3', 'AMPHI-B'],
            'activites' => ['Atelier Git et GitHub', 'Hackathon ENSET', 'Formation Laravel', 'Journée Open Source', 'Atelier React']],
        ['nom' => 'Club Cybersécurité', 'categorie' => 'Scientifique', 'creation' => '2019-11-12', 'espaces' => ['LABO-INFO-3', 'SALLE-CONF'],
            'activites' => ['CTF d’initiation', 'Conférence sécurité des applications web', 'Atelier Linux et ligne de commande', 'Compétition CTF inter-écoles', 'Atelier OSINT']],
        ['nom' => 'Club Robotique', 'categorie' => 'Scientifique', 'creation' => '2015-02-20', 'espaces' => ['SALLE-12', 'HALL'],
            'activites' => ['Atelier Arduino', 'Compétition de robots suiveurs de ligne', 'Atelier impression 3D', 'Exposition des projets robotiques']],
        ['nom' => 'Club Théâtre et Arts', 'categorie' => 'Culturel', 'creation' => '2010-10-18', 'espaces' => ['AMPHI-A', 'SALLE-12'],
            'activites' => ['Soirée théâtre', 'Atelier d’improvisation', 'Exposition photo', 'Ciné-club']],
        ['nom' => 'Club Sport', 'categorie' => 'Sportif', 'creation' => '2008-09-25', 'espaces' => ['TERRAIN'],
            'activites' => ['Tournoi de football', 'Tournoi de basketball', 'Course solidaire', 'Tournoi de ping-pong']],
        ['nom' => 'Club Enactus', 'categorie' => 'Social', 'creation' => '2017-03-08', 'espaces' => ['SALLE-CONF', 'SALLE-12'],
            'activites' => ['Collecte de dons', 'Atelier pitch', 'Journée de l’entrepreneuriat', 'Visite d’une association locale']],
    ];

    /** Activities held off campus: they have a lieu and no room booking. */
    private const HORS_CAMPUS = [
        'Course solidaire' => 'Corniche de Mohammedia',
        'Visite d’une association locale' => 'Association Al Amal, Mohammedia',
    ];

    private const ADE_ACTIVITES = ['Journée d’intégration', 'Forum des clubs', 'Gala de fin d’année'];

    private const ESPACES = [
        ['AMPHI-A', 200, true, 'Amphithéâtre'],
        ['AMPHI-B', 120, true, 'Amphithéâtre'],
        ['SALLE-12', 40, true, 'Salle de cours'],
        ['SALLE-14', 40, false, 'Salle de cours'],
        ['LABO-INFO-3', 30, true, 'Laboratoire'],
        ['SALLE-CONF', 80, true, 'Salle de conférence'],
        ['TERRAIN', 300, true, 'Terrain de sport'],
        ['HALL', 150, true, 'Hall d’exposition'],
    ];

    private const PRENOMS = ['Salma', 'Youssef', 'Lina', 'Adam', 'Hind', 'Omar', 'Imane', 'Mehdi', 'Kawtar', 'Anas',
        'Nour', 'Hamza', 'Aya', 'Ilyas', 'Sara', 'Reda', 'Meryem', 'Zakaria', 'Douae', 'Ayoub',
        'Khadija', 'Othmane', 'Rania', 'Amine', 'Houda', 'Soufiane', 'Fatima Zahra', 'Bilal', 'Chaimae', 'Yassine'];

    private const NOMS = ['Amrani', 'Bennani', 'Berrada', 'Idrissi', 'Alami', 'El Fassi', 'Tazi', 'Chraibi', 'Benjelloun', 'Lahlou',
        'Ouazzani', 'Sefrioui', 'Kettani', 'Naciri', 'Bouzidi', 'El Mansouri', 'Zniber', 'Hajji', 'Rachidi', 'Saidi',
        'Moussaoui', 'Filali', 'Belkadi', 'Skalli', 'Bakkali', 'Tahiri', 'Guessous', 'Squalli', 'Jabri', 'Ziani'];

    private const NIVEAUX = Niveaux::ALL;

    private const MOTIFS_REFUS = [
        'Budget trop élevé par rapport aux activités prévues ce mois-ci.',
        'Date en période d’examens : merci de proposer une autre date.',
        'Programme incomplet : ajouter les intervenants et le déroulé.',
        'Salle demandée indisponible, et aucune alternative proposée.',
    ];

    private CarbonImmutable $today;

    private string $password;

    /** @var array<string, bool> */
    private array $generatedKeys = [];

    /** @var array<string, true> rooms already booked, keyed "date|room" */
    private array $occupied = [];

    public function run(): void
    {
        if (DB::table('club')->exists() || DB::table('activite')->exists()) {
            $this->command?->warn('Clubs or activities already exist: demo data not added.');

            return;
        }

        mt_srand(2026);
        $this->today = CarbonImmutable::today();
        $this->password = Hash::make(self::PASSWORD);

        DB::transaction(function () {
            $current = AnneeUniversitaire::current($this->today);
            $years = [new AnneeUniversitaire($current->debut - 1), $current];

            $administration = $this->user('administration', 'Karim', 'Ouahbi', User::ROLE_ADMINISTRATION, AdminRoles::DIRECTEUR);
            DB::table('administration')->insert(['id_utilisateur' => $administration]);

            $responsable = null;
            foreach (AdminRoles::OFFICIAL_ACCOUNTS as $official) {
                $officialId = $this->user(
                    $official['email_local'],
                    $official['prenom'],
                    $official['nom'],
                    User::ROLE_ADMINISTRATION,
                    $official['admin_role'],
                );
                DB::table('administration')->insert(['id_utilisateur' => $officialId]);

                // Pr. Nezha Benmousa (adjoint_vie_etudiante) is the official Responsable Vie Estudiantine.
                if ($official['admin_role'] === AdminRoles::ADJOINT_VIE_ETUDIANTE) {
                    $responsable = $officialId;
                    DB::table('responsable_vie_estudiantine')->insert(['id_utilisateur' => $officialId]);
                }
            }
            $responsable ??= $administration;

            $parrains = [
                $this->parrain('parrain', 'Samira', 'El Idrissi', 'Génie informatique'),
                $this->parrain('parrain.meca', 'Hassan', 'Kabbaj', 'Génie mécanique'),
                $this->parrain('marraine.lettres', 'Latifa', 'Cherkaoui', 'Langues et communication'),
                $this->parrain('parrain.eco', 'Driss', 'Amrani', 'Économie et gestion'),
            ];

            $students = $this->students();
            $president = $students[0];
            $etudiant = $students[1];

            $espaces = array_column(self::ESPACES, 0);
            foreach (self::ESPACES as [$num, $capacite, $disponible, $type]) {
                DB::table('espace')->insert(['num_espace' => $num, 'capacite' => $capacite, 'disponibilite' => $disponible, 'type_espace' => $type]);
            }

            // Club sponsors: the demo parrain sponsors the two first clubs.
            $sponsors = [$parrains[0], $parrains[0], $parrains[1], $parrains[2], $parrains[1], $parrains[3]];
            $clubs = [];
            foreach (self::CLUBS as $i => $club) {
                $clubs[$i] = $this->insert('club', 'id_club', [
                    'nom' => $club['nom'],
                    'date_creation' => $club['creation'],
                    'categorie' => $club['categorie'],
                    'logo' => null,
                    'email_club' => Str::slug($club['nom']).'@'.self::DOMAIN,
                    'id_utilisateur' => $sponsors[$i],
                ]);
            }

            $members = $this->memberships($clubs, $students, $etudiant);

            // Bureaux: last year's (ended) and this year's (current). The demo president leads Club Cybersécurité.
            // Each student belongs to at most one club bureau per academic year.
            $assignedByYear = [0 => [], 1 => []];
            foreach ($clubs as $i => $clubId) {
                $pool = array_values(array_diff($members[$clubId], [$etudiant, $president]));
                foreach ($years as $y => $year) {
                    $isCurrent = $y === 1;
                    $bureau = $this->insert('bureau', 'id_bureau', [
                        'date_debut_mandat' => $year->start(),
                        'date_fin_mandat' => $isCurrent ? null : $year->end(),
                        'statut_mandat' => $isCurrent ? 'actif' : 'termine',
                        'id_club' => $clubId,
                    ]);
                    $available = array_values(array_diff($pool, $assignedByYear[$y]));
                    $leader = DB::table('etudiant')->whereIn('id_utilisateur', $available)->get()
                        ->first(fn (object $student): bool => Niveaux::eligibleForPresident($student->niveau))->id_utilisateur;
                    $team = array_slice([$leader, ...array_diff($available, [$leader])], 0, 4);
                    if ($isCurrent && $i === 1) {
                        $team[0] = $president;
                    }
                    foreach (['Président', 'Vice-président', 'Secrétaire général', 'Trésorier'] as $k => $fonction) {
                        $memberId = $team[$k];
                        $assignedByYear[$y][] = $memberId;
                        DB::table('appartenir')->insert(['id_utilisateur' => $memberId, 'id_bureau' => $bureau, 'fonction' => $fonction]);
                    }
                }
            }

            foreach ($years as $y => $year) {
                $ade = $this->insert('ade', 'id_ade', ['annee_universitaire' => $year->label(), 'email_ade' => 'ade@'.self::DOMAIN]);
                $team = array_slice($students, 50 + $y * 5, 5);
                $leader = DB::table('etudiant')->whereIn('id_utilisateur', $team)->get()
                    ->first(fn (object $student): bool => Niveaux::eligibleForPresident($student->niveau))->id_utilisateur;
                $team = [$leader, ...array_values(array_diff($team, [$leader]))];
                foreach (['Président', 'Vice-présidente', 'Secrétaire générale', 'Trésorier', 'Chargé de communication'] as $k => $poste) {
                    DB::table('composer')->insert(['id_ade' => $ade, 'id_utilisateur' => $team[$k], 'poste' => $poste]);
                }

                $planned = [];
                foreach ($clubs as $i => $clubId) {
                    $names = self::CLUBS[$i]['activites'];
                    $offset = $y * 2;
                    for ($n = 0; $n < 4; $n++) {
                        $planned[] = ['nom' => $names[($n + $offset) % count($names)], 'clubs' => [$clubId], 'club_index' => $i, 'ade' => null];
                    }
                }
                foreach (self::ADE_ACTIVITES as $nom) {
                    $planned[] = ['nom' => $nom, 'clubs' => [], 'club_index' => null, 'ade' => $ade];
                }

                foreach ($planned as $activity) {
                    // About one club activity in seven is co-organised with another club.
                    if ($activity['clubs'] !== [] && mt_rand(1, 100) <= 15) {
                        $activity['clubs'][] = $clubs[($activity['club_index'] + mt_rand(1, 5)) % count($clubs)];
                    }
                    $this->activity($activity, $year, $members, $students, $espaces, $responsable, $administration);
                }
            }
        });
    }

    /**
     * @param  array{nom: string, clubs: list<int>, club_index: int|null, ade: int|null}  $plan
     * @param  array<int, list<string>>  $members
     * @param  list<string>  $students
     * @param  list<string>  $espaces
     */
    private function activity(array $plan, AnneeUniversitaire $year, array $members, array $students, array $espaces, string $responsable, string $administration): void
    {
        $date = $this->dateFor($plan['nom'], $year);
        $isAde = $plan['ade'] !== null;
        $budget = $isAde ? mt_rand(80, 250) * 100 : mt_rand(5, 60) * 100;
        $start = mt_rand(9, 15);
        $duration = $isAde ? 4 : mt_rand(2, 3);

        $roll = mt_rand(1, 100);
        if ($date->lt($this->today)) {
            $statut = match (true) {
                $roll <= 13 => StatutActivite::Refusee,
                $roll <= 17 => StatutActivite::Annulee,
                // Last year's activities have mostly been archived since.
                $year->debut < AnneeUniversitaire::current($this->today)->debut && mt_rand(1, 100) <= 60 => StatutActivite::Archivee,
                default => StatutActivite::Realisee,
            };
        } else {
            $statut = match (true) {
                $roll <= 12 => StatutActivite::Refusee,
                $roll <= 50 || $date->gt($this->today->addMonths(3)) => StatutActivite::EnAttente,
                default => StatutActivite::Validee,
            };
        }
        $done = in_array($statut->value, StatutActivite::realisees(), true);

        $id = $this->insert('activite', 'id_activite', [
            'nom' => $plan['nom'].($isAde ? ' '.$year->label() : ''),
            'date_activite' => $date->toDateString(),
            'description' => 'Activité organisée par '.($isAde ? 'l’ADE' : 'le club').' pour les étudiants de l’ENSET.',
            'budget' => $budget,
            'cout_reel' => $done ? round($budget * mt_rand(70, 115) / 100, -1) : null,
            'statut' => $statut->value,
            'heure_debut' => sprintf('%02d:00', $start),
            'heure_fin' => sprintf('%02d:00', $start + $duration),
            'lieu' => self::HORS_CAMPUS[$plan['nom']] ?? null,
            'id_ade' => $plan['ade'],
        ]);
        foreach ($plan['clubs'] as $clubId) {
            DB::table('proposer')->insert(['id_club' => $clubId, 'id_activite' => $id]);
        }

        // Decision of the Responsable Vie Estudiantine, always in the past.
        if ($statut !== StatutActivite::EnAttente) {
            $refused = $statut === StatutActivite::Refusee;
            $decidedAt = $date->subDays(mt_rand(8, 30))->setTime(mt_rand(9, 17), mt_rand(0, 59));
            if ($decidedAt->gte($this->today)) {
                $decidedAt = $this->today->subDays(mt_rand(1, 6))->setTime(mt_rand(9, 17), mt_rand(0, 59));
            }
            $this->insert('decider', 'id_decision', [
                'id_activite' => $id,
                'id_utilisateur' => $responsable,
                'statut_validation' => $refused ? StatutActivite::Refusee->value : StatutActivite::Validee->value,
                'date_decision' => $decidedAt,
                'commentaire' => $refused ? self::MOTIFS_REFUS[mt_rand(0, count(self::MOTIFS_REFUS) - 1)] : (mt_rand(1, 3) === 1 ? 'Validée, bonne organisation.' : null),
            ]);
        }

        // Room booking, unless the activity is off campus or was cancelled.
        if (! isset(self::HORS_CAMPUS[$plan['nom']]) && $statut !== StatutActivite::Annulee) {
            $reservationStatus = match ($statut) {
                StatutActivite::EnAttente => StatutReservation::EnAttente,
                StatutActivite::Refusee => StatutReservation::Refusee,
                default => StatutReservation::Acceptee,
            };
            $wanted = $isAde ? ['AMPHI-A', 'HALL'] : self::CLUBS[$plan['club_index']]['espaces'];
            $room = $this->freeRoom($date, [...$wanted, ...$espaces]);
            $reservation = $this->insert('reservation', 'id_reservation', [
                'date_reservation' => $date->toDateString(),
                'motivation' => 'Salle pour « '.$plan['nom'].' ».',
                'statut_reservation' => $reservationStatus->value,
                'heure_debut' => sprintf('%02d:00', $start),
                'heure_fin' => sprintf('%02d:00', $start + $duration),
                'id_utilisateur' => $reservationStatus === StatutReservation::EnAttente ? null : $administration,
                'id_activite' => $id,
            ]);
            DB::table('porter_sur')->insert(['id_reservation' => $reservation, 'num_espace' => $room]);
            foreach ($plan['clubs'] as $clubId) {
                DB::table('effectuer')->insert(['id_club' => $clubId, 'id_reservation' => $reservation]);
            }
        }

        // Participants of carried-out activities.
        if ($done) {
            $pool = $isAde ? $students : array_values(array_unique(array_merge(...array_map(fn ($c) => $members[$c], $plan['clubs']))));
            $share = $isAde ? mt_rand(35, 70) : mt_rand(45, 90);
            foreach ($pool as $student) {
                if (mt_rand(1, 100) <= $share) {
                    DB::table('participer')->insert(['id_utilisateur' => $student, 'id_activite' => $id]);
                }
            }
        }

        // Documents: a poster for validated activities, plus the participant list once done.
        if ($done || $statut === StatutActivite::Validee) {
            $poster = $this->insert('document', 'id_document', [
                'objet' => 'Affiche : '.$plan['nom'],
                'type_document' => 'affiche',
                'url_fichier' => 'documents/affiche-'.$id.'.pdf',
                'date_creation' => min($date->subDays(10), $this->today->subDay()),
                'id_utilisateur' => $administration,
                'id_activite' => $id,
            ]);
            if ($plan['ade'] !== null || mt_rand(1, 2) === 1) {
                DB::table('pre_valider')->insert([
                    'id_ade' => $plan['ade'] ?? DB::table('ade')->where('annee_universitaire', $year->label())->value('id_ade'),
                    'id_document' => $poster,
                    'date_avis' => min($date->subDays(9), $this->today->subDay()),
                    'commentaire' => 'Avis favorable.',
                ]);
            }
        }
        if ($done) {
            $this->insert('document', 'id_document', [
                'objet' => 'Liste des participants : '.$plan['nom'],
                'type_document' => 'liste',
                'url_fichier' => 'documents/participants-'.$id.'.pdf',
                'date_creation' => min($date->addDay(), $this->today),
                'id_utilisateur' => $administration,
                'id_activite' => $id,
            ]);
        }
    }

    /**
     * A weekday between October and June of the academic year.
     */
    private function dateFor(string $nom, AnneeUniversitaire $year): CarbonImmutable
    {
        $months = [10, 11, 12, 1, 2, 3, 4, 5, 6];
        $month = match ($nom) {
            'Journée d’intégration' => 10,
            'Forum des clubs' => 11,
            'Gala de fin d’année' => 6,
            default => $months[mt_rand(0, count($months) - 1)],
        };
        $date = CarbonImmutable::create($month >= 9 ? $year->debut : $year->debut + 1, $month, mt_rand(3, 26));

        // Saturday and Sunday move to the next Monday.
        return $date->isWeekend() ? $date->next(CarbonImmutable::MONDAY) : $date;
    }

    /**
     * The first wanted room not yet booked that day. Bookings never overlap.
     *
     * @param  list<string>  $rooms
     */
    private function freeRoom(CarbonImmutable $date, array $rooms): string
    {
        foreach (array_unique($rooms) as $room) {
            $key = $date->toDateString().'|'.$room;
            if ($room !== 'SALLE-14' && ! isset($this->occupied[$key])) {
                $this->occupied[$key] = true;

                return $room;
            }
        }

        return $rooms[0];
    }

    /**
     * 60 students. The first is the demo president, the second the demo student.
     *
     * @return list<string>
     */
    private function students(): array
    {
        $ids = [];
        for ($i = 0; $i < 60; $i++) {
            [$prenom, $nom] = match ($i) {
                0 => ['Ismail', 'Bennis'],
                1 => ['Aya', 'Mansouri'],
                default => [self::PRENOMS[$i % 30], self::NOMS[($i * 7 + intdiv($i, 30)) % 30]],
            };
            $login = match ($i) {
                0 => 'president',
                1 => 'etudiant',
                default => Str::slug($prenom.'.'.$nom, '.').'.'.$i,
            };
            $id = $this->user($login, $prenom, $nom, User::ROLE_ETUDIANT);
            $eligible = Niveaux::eligibleLevels();
            // Keep seeded bureau/ADE candidates (0, 2..59) eligible; assign final-year levels only to non-officer slots.
            $niveau = ($i === 1)
                ? Niveaux::FINAL_YEARS[0]
                : ($i === 0 ? 'BDCC2' : $eligible[$i % count($eligible)]);
            $apogee = (string) (22100000 + $i * 37);
            DB::table('etudiant')->insert([
                'id_utilisateur' => $id,
                'apogee' => $apogee,
                'niveau' => $niveau,
                'date_naissance' => CarbonImmutable::create(2002 + $i % 5, $i % 12 + 1, $i % 27 + 1)->toDateString(),
            ]);
            if (DbSchema::hasTable('student_roster')) {
                DB::table('student_roster')->updateOrInsert(
                    ['email' => Str::lower($login.'@'.self::DOMAIN)],
                    [
                        'apogee' => $apogee,
                        'niveau' => $niveau,
                        'annee_universitaire' => AnneeUniversitaire::current($this->today)->label(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ],
                );
            }
            $ids[] = $id;
        }

        if (DbSchema::hasTable('student_roster')) {
            $yearLabel = AnneeUniversitaire::current($this->today)->label();
            foreach ([
                ['email' => 'amina.chakir-etu@etu.univh2c.ma', 'apogee' => '23001122', 'niveau' => 'BDCC2'],
                ['email' => 'karim.tazi-etu@etu.univh2c.ma', 'apogee' => '24003344', 'niveau' => 'CCN1'],
                ['email' => 'nada.berrada-etu@etu.univh2c.ma', 'apogee' => '22005566', 'niveau' => 'SDIA2'],
            ] as $pending) {
                DB::table('student_roster')->updateOrInsert(
                    ['email' => $pending['email']],
                    [
                        'apogee' => $pending['apogee'],
                        'niveau' => $pending['niveau'],
                        'annee_universitaire' => $yearLabel,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ],
                );
            }
        }

        return $ids;
    }

    /**
     * Each student joins one to three clubs. The demo student is a plain member of two clubs.
     *
     * @param  list<int>  $clubs
     * @param  list<string>  $students
     * @return array<int, list<string>> students per club id
     */
    private function memberships(array $clubs, array $students, string $etudiant): array
    {
        $members = array_fill_keys($clubs, []);
        foreach ($students as $i => $student) {
            $chosen = match (true) {
                $student === $etudiant => [$clubs[0], $clubs[3]],
                $i === 0 => [$clubs[1], $clubs[0]],
                // Students 2 to 49 are spread evenly: 8 per club, enough for two distinct bureaux.
                $i < 50 => [$clubs[$i % 6]],
                default => [],
            };
            for ($extra = mt_rand(0, 2); $extra > 0; $extra--) {
                $chosen[] = $clubs[mt_rand(0, 5)];
            }
            foreach (array_unique($chosen) as $club) {
                DB::table('adherer')->insert([
                    'id_club' => $club,
                    'id_utilisateur' => $student,
                    'date_adhesion' => $this->today->subDays(mt_rand(20, 700))->toDateString(),
                ]);
                $members[$club][] = $student;
            }
        }

        return $members;
    }

    private function parrain(string $login, string $prenom, string $nom, string $departement): string
    {
        $id = $this->user($login, $prenom, $nom, User::ROLE_MARRAIN_PARRAIN);
        DB::table('marrain_parrain')->insert(['id_utilisateur' => $id, 'departement' => $departement]);

        return $id;
    }

    private function user(string $login, string $prenom, string $nom, string $role, ?string $adminRole = null): string
    {
        $id = (string) Str::uuid();
        $row = [
            'id_utilisateur' => $id,
            'nom' => $nom,
            'prenom' => $prenom,
            'email' => $login.'@'.self::DOMAIN,
            'tel' => null,
            'role' => $role,
            'email_verified_at' => now(),
            'password' => $this->password,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        if ($adminRole !== null && DbSchema::hasColumn('users', 'admin_role')) {
            $row['admin_role'] = $adminRole;
        }

        DB::table('users')->insert($row);

        return $id;
    }

    /**
     * Inserts a row and returns its id. The ids in Supabase may be identity columns or plain bigints,
     * so the key is generated by the database when it can, and computed (max + 1) otherwise.
     *
     * @param  array<string, mixed>  $row
     */
    private function insert(string $table, string $key, array $row): int
    {
        $this->generatedKeys[$table] ??= (bool) DB::scalar(
            "select a.attidentity <> '' or d.adbin is not null
             from pg_attribute a left join pg_attrdef d on d.adrelid = a.attrelid and d.adnum = a.attnum
             where a.attrelid = ?::regclass and a.attname = ?",
            [$table, $key],
        );

        if ($this->generatedKeys[$table]) {
            return (int) DB::table($table)->insertGetId($row, $key);
        }

        $id = (int) DB::table($table)->max($key) + 1;
        DB::table($table)->insert([$key => $id, ...$row]);

        return $id;
    }
}
