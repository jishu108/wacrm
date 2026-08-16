<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('conversation_id');
            $table->string('sender_type')->default('customer');
            $table->uuid('sender_id')->nullable();
            $table->string('content_type')->default('text');
            $table->text('content_text')->nullable();
            $table->text('media_url')->nullable();
            $table->string('media_type')->nullable();
            $table->string('template_name')->nullable();
            $table->string('message_id')->nullable();
            $table->string('status')->default('sent');
            $table->uuid('reply_to_message_id')->nullable();
            $table->string('interactive_reply_id')->nullable();
            $table->json('interactive_payload')->nullable();
            $table->boolean('ai_generated')->default(false);
            $table->timestamps();

            $table->foreign('conversation_id')
                ->references('id')
                ->on('conversations')
                ->cascadeOnDelete();

            $table->foreign('sender_id')
                ->references('id')
                ->on('users')
                ->nullOnDelete();

            $table->foreign('reply_to_message_id')
                ->references('id')
                ->on('messages')
                ->nullOnDelete();

            $table->unique(['conversation_id', 'message_id']);
            $table->index(['conversation_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};
