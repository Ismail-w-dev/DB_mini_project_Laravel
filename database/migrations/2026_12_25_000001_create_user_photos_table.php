<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('user_photos')) {
            Schema::create('user_photos', function (Blueprint $table) {
                $table->foreignUuid('id_utilisateur')->primary()->constrained('users', 'id_utilisateur')->cascadeOnDelete();
                $table->text('contenu');
                $table->timestamp('updated_at');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_photos');
    }
};
