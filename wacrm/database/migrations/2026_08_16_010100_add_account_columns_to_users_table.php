<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Nullable: set within the registration transaction, after the
            // account row is created (circular FK is broken by this ordering).
            $table->uuid('account_id')->nullable()->after('id');
            $table->string('account_role')->nullable()->after('account_id');

            $table->foreign('account_id')
                ->references('id')
                ->on('accounts')
                ->cascadeOnDelete();

            $table->index(['account_id', 'account_role']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['account_id']);
            $table->dropIndex(['account_id', 'account_role']);
            $table->dropColumn(['account_id', 'account_role']);
        });
    }
};
