<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->timestamp('archived_at')->nullable()->index());

        Schema::create('year_backups', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20);
            $table->string('annee', 20);
            $table->json('resume');
            $table->foreignUuid('created_by')->nullable()->constrained('users', 'id_utilisateur')->nullOnDelete();
            $table->timestamp('restored_at')->nullable();
            $table->timestamps();
        });

        Schema::create('year_backup_parts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('backup_id')->constrained('year_backups')->cascadeOnDelete();
            $table->string('section', 40);
            $table->unsignedInteger('position');
            $table->unsignedInteger('lignes');
            $table->longText('contenu');
            $table->index(['backup_id', 'section', 'position']);
        });

        Schema::create('club_pending_members', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('club_id');
            $table->string('apogee', 20)->index();
            $table->timestamps();
            $table->unique(['club_id', 'apogee']);
        });

        Schema::create('club_announcements', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('club_id')->index();
            $table->foreignUuid('author_id')->nullable()->constrained('users', 'id_utilisateur')->nullOnDelete();
            $table->string('titre', 120);
            $table->text('contenu');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('club_announcements');
        Schema::dropIfExists('club_pending_members');
        Schema::dropIfExists('year_backup_parts');
        Schema::dropIfExists('year_backups');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('archived_at'));
    }
};
