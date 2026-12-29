<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('activity_reports')) {
            return;
        }

        Schema::table('activity_reports', function (Blueprint $table) {
            if (! Schema::hasColumn('activity_reports', 'id_activite')) {
                $table->unsignedBigInteger('id_activite')->nullable();
            }
            if (! Schema::hasColumn('activity_reports', 'submitted_by')) {
                $table->uuid('submitted_by')->nullable();
            }
            if (! Schema::hasColumn('activity_reports', 'notes')) {
                $table->text('notes')->nullable();
            }
            if (! Schema::hasColumn('activity_reports', 'actual_cost')) {
                $table->decimal('actual_cost', 12, 2)->nullable();
            }
            if (! Schema::hasColumn('activity_reports', 'pdf_name')) {
                $table->string('pdf_name', 180)->nullable();
            }
            if (! Schema::hasColumn('activity_reports', 'pdf_size')) {
                $table->unsignedInteger('pdf_size')->nullable();
            }
            if (! Schema::hasColumn('activity_reports', 'pdf_content')) {
                $table->text('pdf_content')->nullable();
            }
            if (! Schema::hasColumn('activity_reports', 'excel_name')) {
                $table->string('excel_name', 180)->nullable();
            }
            if (! Schema::hasColumn('activity_reports', 'excel_mime')) {
                $table->string('excel_mime', 120)->nullable();
            }
            if (! Schema::hasColumn('activity_reports', 'excel_size')) {
                $table->unsignedInteger('excel_size')->nullable();
            }
            if (! Schema::hasColumn('activity_reports', 'excel_content')) {
                $table->text('excel_content')->nullable();
            }
            if (! Schema::hasColumn('activity_reports', 'submitted_at')) {
                $table->timestamp('submitted_at')->nullable();
            }
            if (! Schema::hasColumn('activity_reports', 'created_at')) {
                $table->timestamp('created_at')->nullable();
            }
            if (! Schema::hasColumn('activity_reports', 'updated_at')) {
                $table->timestamp('updated_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        // Additive sync migration: intentionally left as a no-op to avoid dropping production data.
    }
};
