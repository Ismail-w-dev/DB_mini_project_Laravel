<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('chat_conversations')) {
            Schema::create('chat_conversations', function (Blueprint $table) {
                $table->id();
                $table->string('kind', 20); // 'direct' | 'administration'
                $table->string('pair_key', 120)->unique();
                $table->foreignUuid('user_one_id')->constrained('users', 'id_utilisateur')->cascadeOnDelete();
                $table->foreignUuid('user_two_id')->nullable()->constrained('users', 'id_utilisateur')->cascadeOnDelete();
                $table->unsignedBigInteger('last_message_id')->nullable();
                $table->unsignedBigInteger('user_one_last_read_id')->default(0);
                $table->unsignedBigInteger('user_two_last_read_id')->default(0);
                $table->timestamp('last_message_at')->nullable();
                $table->timestamps();

                $table->index(['user_one_id', 'last_message_at'], 'chat_conv_u1_last_msg_idx');
                $table->index(['user_two_id', 'last_message_at'], 'chat_conv_u2_last_msg_idx');
                $table->index(['kind', 'last_message_at'], 'chat_conv_kind_last_msg_idx');
            });
        }

        if (! Schema::hasTable('chat_messages')) {
            Schema::create('chat_messages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('conversation_id')->constrained('chat_conversations')->cascadeOnDelete();
                $table->foreignUuid('sender_id')->constrained('users', 'id_utilisateur')->cascadeOnDelete();
                $table->boolean('sender_as_admin')->default(false);
                $table->text('body');
                $table->timestamp('created_at')->useCurrent();

                $table->index(['conversation_id', 'id'], 'chat_msg_conv_id_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_messages');
        Schema::dropIfExists('chat_conversations');
    }
};
