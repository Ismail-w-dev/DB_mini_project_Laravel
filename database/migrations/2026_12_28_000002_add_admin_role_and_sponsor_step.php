<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'admin_role')) {
            Schema::table('users', fn (Blueprint $table) => $table->string('admin_role', 40)->nullable()->index());
        }

        if (Schema::hasTable('club_creation_requests')) {
            Schema::table('club_creation_requests', function (Blueprint $table) {
                if (! Schema::hasColumn('club_creation_requests', 'proposed_sponsor_id')) {
                    $table->foreignUuid('proposed_sponsor_id')->nullable()->constrained('users', 'id_utilisateur')->nullOnDelete();
                }
                if (! Schema::hasColumn('club_creation_requests', 'sponsor_accepted_at')) {
                    $table->timestamp('sponsor_accepted_at')->nullable();
                }
                if (! Schema::hasColumn('club_creation_requests', 'sponsor_decision_motif')) {
                    $table->text('sponsor_decision_motif')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('club_creation_requests')) {
            Schema::table('club_creation_requests', function (Blueprint $table) {
                $table->dropConstrainedForeignId('proposed_sponsor_id');
                $table->dropColumn(['sponsor_accepted_at', 'sponsor_decision_motif']);
            });
        }

        if (Schema::hasColumn('users', 'admin_role')) {
            Schema::table('users', fn (Blueprint $table) => $table->dropColumn('admin_role'));
        }
    }
};
