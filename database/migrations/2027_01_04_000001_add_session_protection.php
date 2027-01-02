<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vma_login_protection', function (Blueprint $table) {
            $table->boolean('bind_ip')->default(false);
            $table->boolean('single_session')->default(false);
        });
        Schema::table('vma_devices', fn (Blueprint $table) => $table->char('ip_digest', 64)->nullable());
    }

    public function down(): void
    {
        Schema::table('vma_devices', fn (Blueprint $table) => $table->dropColumn('ip_digest'));
        Schema::table('vma_login_protection', fn (Blueprint $table) => $table->dropColumn(['bind_ip', 'single_session']));
    }
};
