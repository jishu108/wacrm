<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->uuid('owner_user_id');
            $table->string('default_currency', 3)->default('USD');
            $table->timestamps();

            $table->foreign('owner_user_id')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();

            // One account per owner (single-membership design).
            $table->unique('owner_user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounts');
    }
};
