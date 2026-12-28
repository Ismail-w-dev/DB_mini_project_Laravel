<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('club_creation_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('applicant_id')->constrained('users', 'id_utilisateur')->cascadeOnDelete();
            $table->string('nom', 100);
            $table->string('categorie', 60);
            $table->string('email_club', 150)->nullable();
            $table->text('description');
            $table->string('demande_pdf_name', 255);
            $table->unsignedInteger('demande_pdf_size');
            $table->longText('demande_pdf_content');
            $table->json('trombinoscope');
            $table->string('statut', 20)->default('en_attente')->index();
            $table->text('decision_motif')->nullable();
            $table->foreignUuid('decided_by')->nullable()->constrained('users', 'id_utilisateur')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->foreignUuid('sponsor_id')->nullable()->constrained('users', 'id_utilisateur')->nullOnDelete();
            $table->unsignedBigInteger('created_club_id')->nullable();
            $table->string('approval_reference', 40)->nullable()->unique();
            $table->longText('approval_pdf_content')->nullable();
            $table->unsignedInteger('approval_pdf_size')->nullable();
            $table->longText('approval_signature_base64')->nullable();
            $table->timestamp('approval_sent_at')->nullable();
            $table->foreignUuid('approval_sent_by')->nullable()->constrained('users', 'id_utilisateur')->nullOnDelete();
            $table->timestamps();

            $table->index(['applicant_id', 'statut']);
        });

        Schema::create('club_bureau_requests', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('club_id')->index();
            $table->foreignUuid('requested_by')->constrained('users', 'id_utilisateur')->cascadeOnDelete();
            $table->json('trombinoscope');
            $table->text('note')->nullable();
            $table->string('statut', 20)->default('en_attente')->index();
            $table->text('decision_motif')->nullable();
            $table->foreignUuid('decided_by')->nullable()->constrained('users', 'id_utilisateur')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['club_id', 'statut']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('club_bureau_requests');
        Schema::dropIfExists('club_creation_requests');
    }
};
