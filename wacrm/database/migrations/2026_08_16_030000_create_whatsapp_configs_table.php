<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_configs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('account_id');
            $table->string('phone_number_id');
            $table->string('waba_id')->nullable();
            $table->text('access_token');
            $table->text('verify_token')->nullable();
            $table->string('status')->default('disconnected');
            $table->timestamp('connected_at')->nullable();
            $table->timestamp('registered_at')->nullable();
            $table->timestamp('subscribed_apps_at')->nullable();
            $table->text('last_registration_error')->nullable();
            $table->boolean('mirror_inbound_media')->default(true);
            $table->timestamps();

            $table->foreign('account_id')
                ->references('id')
                ->on('accounts')
                ->cascadeOnDelete();

            $table->unique('account_id');
            $table->unique('phone_number_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_configs');
    }
};
