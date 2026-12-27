<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('student_roster')) {
            Schema::create('student_roster', function (Blueprint $table) {
                $table->id();
                $table->string('email', 150)->unique();
                $table->string('apogee', 20)->unique();
                $table->string('niveau', 30)->index();
                $table->string('annee_universitaire', 20)->nullable()->index();
                $table->foreignUuid('uploaded_by')->nullable()->constrained('users', 'id_utilisateur')->nullOnDelete();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('student_roster');
    }
};
