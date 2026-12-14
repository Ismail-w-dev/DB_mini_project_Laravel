<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('admin_messages')) {
            Schema::create('admin_messages', function (Blueprint $table) {
                $table->id();
                $table->foreignUuid('sender_id')->constrained('users', 'id_utilisateur')->cascadeOnDelete();
                $table->string('sender_name', 120);
                $table->string('audience_type', 30); // user | club | role | all
                $table->string('audience_target', 100)->nullable();
                $table->string('audience_label', 150);
                $table->string('category', 30)->default('information'); // information | important | avertissement | officiel
                $table->string('subject', 180);
                $table->text('body');
                $table->unsignedInteger('recipients_count')->default(0);
                $table->timestamp('emailed_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('admin_message_recipients')) {
            Schema::create('admin_message_recipients', function (Blueprint $table) {
                $table->id();
                $table->foreignId('message_id')->constrained('admin_messages')->cascadeOnDelete();
                $table->foreignUuid('recipient_id')->constrained('users', 'id_utilisateur')->cascadeOnDelete();
                $table->timestamp('read_at')->nullable();
                $table->timestamp('emailed_at')->nullable();
                $table->timestamps();

                $table->unique(['message_id', 'recipient_id']);
                $table->index(['recipient_id', 'read_at']);
            });
        }

        if (! Schema::hasTable('user_sanctions')) {
            Schema::create('user_sanctions', function (Blueprint $table) {
                $table->id();
                $table->foreignUuid('user_id')->constrained('users', 'id_utilisateur')->cascadeOnDelete();
                $table->foreignUuid('created_by')->constrained('users', 'id_utilisateur')->cascadeOnDelete();
                $table->string('type', 30); // suspension | restriction
                $table->json('capabilities')->nullable();
                $table->text('reason');
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->foreignUuid('revoked_by')->nullable()->constrained('users', 'id_utilisateur')->nullOnDelete();
                $table->text('revoke_reason')->nullable();
                $table->timestamps();

                $table->index(['user_id', 'type', 'revoked_at']);
            });
        }

        if (! Schema::hasTable('club_sanctions')) {
            Schema::create('club_sanctions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('club_id')->index();
                $table->string('club_name', 150)->nullable();
                $table->foreignUuid('created_by')->constrained('users', 'id_utilisateur')->cascadeOnDelete();
                $table->string('type', 30); // suspension | restriction
                $table->json('capabilities')->nullable();
                $table->text('reason');
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->foreignUuid('revoked_by')->nullable()->constrained('users', 'id_utilisateur')->nullOnDelete();
                $table->text('revoke_reason')->nullable();
                $table->timestamps();

                $table->index(['club_id', 'type', 'revoked_at']);
            });
        }

        if (! Schema::hasTable('admin_audit_logs')) {
            Schema::create('admin_audit_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignUuid('actor_id')->constrained('users', 'id_utilisateur')->cascadeOnDelete();
                $table->string('action', 60)->index();
                $table->string('target_type', 40)->nullable();
                $table->string('target_id', 100)->nullable();
                $table->string('target_label', 180)->nullable();
                $table->json('metadata')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('site_announcements')) {
            Schema::create('site_announcements', function (Blueprint $table) {
                $table->id();
                $table->foreignUuid('created_by')->constrained('users', 'id_utilisateur')->cascadeOnDelete();
                $table->string('title', 160);
                $table->text('body');
                $table->string('level', 20)->default('info'); // info | warning | urgent
                $table->boolean('is_active')->default(true)->index();
                $table->timestamp('expires_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('site_announcements');
        Schema::dropIfExists('admin_audit_logs');
        Schema::dropIfExists('club_sanctions');
        Schema::dropIfExists('user_sanctions');
        Schema::dropIfExists('admin_message_recipients');
        Schema::dropIfExists('admin_messages');
    }
};
