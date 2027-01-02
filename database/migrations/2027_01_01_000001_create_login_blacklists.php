<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vma_login_blacklists', function (Blueprint $t) {
            $t->id();
            $t->string('panel_id', 48);
            $t->ipAddress('ip');
            $t->string('type', 12);
            $t->string('reason', 160);
            $t->string('remark', 255)->nullable();
            $t->string('operator_id', 100)->nullable();
            $t->unsignedBigInteger('source_log_id')->nullable();
            $t->dateTime('blocked_at');
            $t->dateTime('expires_at')->nullable();
            $t->dateTime('released_at')->nullable();
            $t->string('released_by', 100)->nullable();
            $t->string('release_reason', 160)->nullable();
            $t->index(['ip', 'panel_id', 'released_at', 'expires_at'], 'vma_login_block_lookup');
            $t->index(['panel_id', 'id']);
        });
        Schema::create('vma_login_protection', function (Blueprint $t) {
            $t->string('panel_id', 48)->primary();
            $t->boolean('enabled');
            $t->unsignedInteger('threshold');
            $t->unsignedInteger('minutes');
            $t->json('durations');
            $t->unsignedInteger('revision');
            $t->unsignedBigInteger('since_event');
        });
        Schema::table('vma_events', fn (Blueprint $t) => $t->index(['panel', 'ip', 'endpoint', 'created_at'], 'vma_login_window'));
    }

    public function down(): void
    {
        if (Schema::hasTable('vma_events') && Schema::hasIndex('vma_events', 'vma_login_window')) {
            Schema::table('vma_events', fn (Blueprint $t) => $t->dropIndex('vma_login_window'));
        }
        Schema::dropIfExists('vma_login_protection');
        Schema::dropIfExists('vma_login_blacklists');
    }
};
