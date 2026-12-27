<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['prenom', 'nom'] as $column) {
            if (! Schema::hasColumn('student_roster', $column)) {
                Schema::table('student_roster', fn (Blueprint $table) => $table->string($column, 50)->nullable());
            }
        }

        Schema::dropIfExists('account_requests');
    }

    public function down(): void
    {
        Schema::table('student_roster', function (Blueprint $table) {
            $table->dropColumn(['prenom', 'nom']);
        });
    }
};
