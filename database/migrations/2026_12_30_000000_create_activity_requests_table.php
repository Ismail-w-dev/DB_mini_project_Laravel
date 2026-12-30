<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_requests', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('id_activite')->unique();
            $table->foreignUuid('submitted_by')->nullable()->constrained('users', 'id_utilisateur')->nullOnDelete();
            $table->string('etape', 20)->index(); // App\Enums\EtapeActivite
            $table->string('pdf_name', 180);
            $table->unsignedInteger('pdf_size');
            $table->longText('pdf_content');
            $table->timestamps();
        });

        $this->accepterTousLesDecideurs();
    }

    /**
     * The widened foreign key of decider is kept: it may already hold decisions of the other roles.
     */
    public function down(): void
    {
        Schema::dropIfExists('activity_requests');
    }

    /**
     * Sponsors, the ADE and the General Secretary now decide too, so decider.id_utilisateur must accept
     * any user. decider was created in Supabase, where its key may only accept the Responsable.
     */
    private function accepterTousLesDecideurs(): void
    {
        if (DB::getDriverName() !== 'pgsql' || ! Schema::hasTable('decider')) {
            return;
        }

        foreach (Schema::getForeignKeys('decider') as $key) {
            if ($key['columns'] === ['id_utilisateur'] && $key['foreign_table'] !== 'users') {
                Schema::table('decider', function (Blueprint $table) use ($key) {
                    $table->dropForeign($key['name']);
                    $table->foreign('id_utilisateur')->references('id_utilisateur')->on('users')->restrictOnDelete();
                });
            }
        }
    }
};
