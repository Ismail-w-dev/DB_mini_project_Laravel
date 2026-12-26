<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('chat_attachments')) {
            Schema::create('chat_attachments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('message_id')->constrained('chat_messages')->cascadeOnDelete();
                $table->string('original_name', 180);
                $table->string('mime_type', 120);
                $table->unsignedInteger('size');
                $table->boolean('is_image')->default(false);
                $table->longText('content');
                $table->timestamp('created_at')->useCurrent();

                $table->index('message_id', 'chat_attachments_message_id_idx');
            });
        }

        if (! Schema::hasTable('admin_message_attachments')) {
            Schema::create('admin_message_attachments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('message_id')->constrained('admin_messages')->cascadeOnDelete();
                $table->string('original_name', 180);
                $table->string('mime_type', 120);
                $table->unsignedInteger('size');
                $table->boolean('is_image')->default(false);
                $table->longText('content');
                $table->timestamp('created_at')->useCurrent();

                $table->index('message_id', 'admin_message_attachments_message_id_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_message_attachments');
        Schema::dropIfExists('chat_attachments');
    }
};
