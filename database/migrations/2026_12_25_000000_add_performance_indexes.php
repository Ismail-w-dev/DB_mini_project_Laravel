<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Indexes targeting the highest sequential-scan tables observed on Supabase
     * (proposer, reservation, activite, decider, adherer, bureau, appartenir, document,
     * club, effectuer, participer, users, user_sanctions, admin_message_recipients).
     *
     * Guarded by table checks so both Supabase PostgreSQL and partial SQLite test schemas
     * run cleanly and idempotently.
     *
     * @var list<array{table: string, name: string, columns: string}>
     */
    private const INDEXES = [
        ['table' => 'proposer', 'name' => 'proposer_id_activite_id_club_idx', 'columns' => '(id_activite, id_club)'],
        ['table' => 'activite', 'name' => 'activite_statut_date_idx', 'columns' => '(statut, date_activite)'],
        ['table' => 'activite', 'name' => 'activite_date_id_desc_idx', 'columns' => '(date_activite desc, id_activite desc)'],
        ['table' => 'reservation', 'name' => 'reservation_activite_statut_idx', 'columns' => '(id_activite, statut_reservation)'],
        ['table' => 'reservation', 'name' => 'reservation_statut_date_idx', 'columns' => '(statut_reservation, date_reservation)'],
        ['table' => 'decider', 'name' => 'decider_activite_date_desc_idx', 'columns' => '(id_activite, date_decision desc)'],
        ['table' => 'decider', 'name' => 'decider_date_desc_idx', 'columns' => '(date_decision desc)'],
        ['table' => 'adherer', 'name' => 'adherer_utilisateur_club_idx', 'columns' => '(id_utilisateur, id_club)'],
        ['table' => 'appartenir', 'name' => 'appartenir_bureau_utilisateur_idx', 'columns' => '(id_bureau, id_utilisateur)'],
        ['table' => 'bureau', 'name' => 'bureau_club_statut_debut_idx', 'columns' => '(id_club, statut_mandat, date_debut_mandat desc)'],
        ['table' => 'club', 'name' => 'club_utilisateur_idx', 'columns' => '(id_utilisateur)'],
        ['table' => 'document', 'name' => 'document_date_activite_idx', 'columns' => '(date_creation, id_activite)'],
        ['table' => 'document', 'name' => 'document_activite_idx', 'columns' => '(id_activite)'],
        ['table' => 'effectuer', 'name' => 'effectuer_reservation_club_idx', 'columns' => '(id_reservation, id_club)'],
        ['table' => 'participer', 'name' => 'participer_activite_utilisateur_idx', 'columns' => '(id_activite, id_utilisateur)'],
        ['table' => 'users', 'name' => 'users_role_idx', 'columns' => '(role)'],
        ['table' => 'user_sanctions', 'name' => 'user_sanctions_user_revoked_idx', 'columns' => '(user_id, revoked_at)'],
        ['table' => 'admin_message_recipients', 'name' => 'admin_message_recipients_recipient_id_desc_idx', 'columns' => '(recipient_id, id desc)'],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $index) {
            if (! Schema::hasTable($index['table'])) {
                continue;
            }

            DB::statement(sprintf(
                'create index if not exists %s on %s %s',
                $index['name'],
                $index['table'],
                $index['columns'],
            ));
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::INDEXES) as $index) {
            if (! Schema::hasTable($index['table'])) {
                continue;
            }

            DB::statement(sprintf('drop index if exists %s', $index['name']));
        }
    }
};
