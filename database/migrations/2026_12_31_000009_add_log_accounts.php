<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vma_events', function (Blueprint $t) {
            $t->string('username', 128)->nullable();
            $t->string('target_account', 100)->nullable();
            $t->index(['panel', 'created_at', 'id']);
            $t->index(['panel', 'username', 'created_at']);
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('vma_events')) {
            return;
        }
        Schema::table('vma_events', function (Blueprint $t) {
            $t->dropIndex(['panel', 'created_at', 'id']);
            $t->dropIndex(['panel', 'username', 'created_at']);
            $t->dropColumn(['username', 'target_account']);
        });
    }
};
