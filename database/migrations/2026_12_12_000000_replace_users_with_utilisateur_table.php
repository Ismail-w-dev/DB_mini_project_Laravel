<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Replace Laravel's default users table with the project's utilisateur table.
     */
    public function up(): void
    {
        if (DB::table('users')->exists()) {
            throw new RuntimeException('The users table is not empty: move its rows before running this migration.');
        }

        Schema::drop('users');

        if (Schema::hasTable('utilisateur')) {
            // Laravel handles logins, so an account no longer needs a Supabase Auth user.
            DB::statement('ALTER TABLE utilisateur DROP CONSTRAINT IF EXISTS utilisateur_id_utilisateur_fkey');

            // Foreign keys pointing to utilisateur (etudiant, administration...) follow the rename.
            Schema::rename('utilisateur', 'users');
        } else {
            // utilisateur was created outside the migrations, so a new database does not have it.
            Schema::create('users', function (Blueprint $table) {
                $table->uuid('id_utilisateur')->primary();
                $table->string('nom', 100);
                $table->string('prenom', 100);
                $table->string('email', 150)->unique();
                $table->string('tel', 20)->nullable();
                $table->string('role', 50);
            });
        }

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });

        $this->recreateSessionsTable(fn (Blueprint $table) => $table->foreignUuid('user_id')->nullable()->index());
    }

    /**
     * Restore utilisateur and Laravel's default users table.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['email_verified_at', 'password', 'remember_token', 'created_at', 'updated_at']);
        });

        Schema::rename('users', 'utilisateur');

        // Fails if an account has no matching Supabase Auth user.
        if (Schema::hasTable('auth.users')) {
            DB::statement('ALTER TABLE utilisateur ADD CONSTRAINT utilisateur_id_utilisateur_fkey FOREIGN KEY (id_utilisateur) REFERENCES auth.users (id) ON DELETE CASCADE');
        }

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });

        $this->recreateSessionsTable(fn (Blueprint $table) => $table->foreignId('user_id')->nullable()->index());
    }

    /**
     * A bigint user_id cannot be converted to a UUID, so sessions are recreated (this logs everyone out).
     */
    private function recreateSessionsTable(Closure $addUserId): void
    {
        Schema::dropIfExists('sessions');

        Schema::create('sessions', function (Blueprint $table) use ($addUserId) {
            $table->string('id')->primary();
            $addUserId($table);
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }
};
