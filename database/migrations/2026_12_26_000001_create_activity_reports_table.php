<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('activity_reports')) {
            Schema::create('activity_reports', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('id_activite')->unique();
                $table->foreignUuid('submitted_by')->constrained('users', 'id_utilisateur')->cascadeOnDelete();
                $table->text('summary');
                $table->text('outcomes')->nullable();
                $table->text('issues')->nullable();
                $table->decimal('actual_cost', 12, 2)->nullable();
                $table->json('present_students');
                $table->unsignedInteger('present_count')->default(0);
                $table->timestamp('submitted_at');
                $table->timestamps();

                $table->index('submitted_at', 'activity_reports_submitted_at_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_reports');
    }
};
