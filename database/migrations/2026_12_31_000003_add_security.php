<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vma_factors', function (Blueprint $t) {
            $t->char('principal', 64)->primary();
            $t->text('secret')->nullable();
            $t->unsignedBigInteger('counter')->default(0);
            $t->text('pending')->nullable();
            $t->uuid('challenge')->nullable();
            $t->unsignedBigInteger('pending_token')->nullable();
            $t->unsignedBigInteger('deadline')->nullable();
            $t->unsignedInteger('revision')->default(1);
        });
        Schema::create('vma_devices', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->unsignedBigInteger('token_id')->unique();
            $t->char('scope', 64);
            $t->string('account', 100);
            $t->string('client', 80);
            $t->string('network', 64);
            $t->unsignedInteger('factor_revision');
            $t->timestamp('started');
            $t->timestamp('seen');
            $t->index(['scope', 'account', 'seen']);
        });
        Schema::table('vma_events', function (Blueprint $t) {
            $t->char('scope', 64)->nullable();
            $t->index(['scope', 'created_at', 'id']);
        });
    }

    public function down(): void
    {
        if (! app()->runningUnitTests() && Schema::hasTable('vma_factors') && DB::table('vma_factors')->whereNotNull('secret')->exists()) {
            throw new RuntimeException('Existing authenticators must be preserved. Refusing destructive rollback.');
        }
        if (Schema::hasTable('vma_events')) {
            Schema::table('vma_events', function (Blueprint $t) {
                $t->dropIndex(['scope', 'created_at', 'id']);
                $t->dropColumn('scope');
            });
        }
        Schema::dropIfExists('vma_devices');
        Schema::dropIfExists('vma_factors');
    }
};
