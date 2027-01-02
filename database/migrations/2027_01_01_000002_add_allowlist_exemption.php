<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vma_login_protection', fn (Blueprint $t) => $t->boolean('allowlist_exempt')->default(true));
        Schema::table('vma_events', fn (Blueprint $t) => $t->boolean('auto_block_exempt')->default(false));
    }

    public function down(): void
    {
        if (Schema::hasColumn('vma_events', 'auto_block_exempt')) {
            Schema::table('vma_events', fn (Blueprint $t) => $t->dropColumn('auto_block_exempt'));
        }
        Schema::table('vma_login_protection', fn (Blueprint $t) => $t->dropColumn('allowlist_exempt'));
    }
};
