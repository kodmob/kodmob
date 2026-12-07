<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Jarvis tabloları:
 *
 * - `jarvis_conversations` / `jarvis_messages`: Claude sohbetleri. Mesaj içeriği
 *   API'nin blok biçiminde, değiştirilmeden saklanır (yalnızca eklenir).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jarvis_conversations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('title', 190);
            $table->string('model', 60);
            $table->boolean('pending')->default(false);
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->index(['user_id', 'updated_at']);
        });

        Schema::create('jarvis_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('conversation_id');
            $table->string('role', 12);
            $table->longText('content');
            $table->text('meta')->nullable();
            $table->dateTime('created_at');
            $table->index(['conversation_id', 'id']);
        });
    }

    public function down(): void
    {
        foreach (['jarvis_messages', 'jarvis_conversations'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
