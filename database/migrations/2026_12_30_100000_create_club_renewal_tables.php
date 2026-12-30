<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('club_roles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('club_id');
            $table->foreignUuid('user_id')->constrained('users', 'id_utilisateur')->cascadeOnDelete();
            $table->string('role', 20);
            $table->string('message', 500)->nullable();
            $table->timestamps();

            $table->unique(['club_id', 'user_id', 'role']);
            $table->index(['user_id', 'role']);
        });

        Schema::create('club_suivis', function (Blueprint $table) {
            $table->unsignedBigInteger('club_id')->primary();
            $table->date('echeance')->nullable();
            $table->timestamp('relance_le')->nullable();
            $table->timestamp('appel_le')->nullable();
            $table->timestamp('vide_depuis')->nullable();
            $table->timestamp('archive_le')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('club_suivis');
        Schema::dropIfExists('club_roles');
    }
};
