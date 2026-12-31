<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vma_roles', function (Blueprint $t) {
            $t->string('label', 80)->nullable();
            // Roles provisioned outside the console are sealed by default.
            $t->json('menu_paths')->nullable();
            $t->boolean('managed')->default(false);
        });
        Schema::create('vma_settings', function (Blueprint $t) {
            $t->char('scope', 64);
            $t->string('resource', 16);
            $t->string('item', 150);
            $t->string('label', 80);
            $t->boolean('active');
            $t->integer('position');
            $t->primary(['scope', 'resource', 'item']);
        });
        Schema::create('vma_revisions', function (Blueprint $t) {
            $t->char('scope', 64)->primary();
            $t->unsignedBigInteger('revision')->default(1);
        });
        Schema::table('vma_events', function (Blueprint $t) {
            $t->json('details')->nullable();
            $t->unsignedInteger('duration_ms')->nullable();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('vma_events')) {
            Schema::table('vma_events', fn (Blueprint $t) => $t->dropColumn(['details', 'duration_ms']));
        }
        Schema::dropIfExists('vma_revisions');
        Schema::dropIfExists('vma_settings');
        Schema::table('vma_roles', fn (Blueprint $t) => $t->dropColumn(['label', 'managed', 'menu_paths']));
    }
};
