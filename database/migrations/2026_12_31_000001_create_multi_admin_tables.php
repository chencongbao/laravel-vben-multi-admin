<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vma_roles', function (Blueprint $t) {
            $t->id();
            $t->string('panel', 48);
            $t->string('subject', 100);
            $t->string('code', 80);
            $t->boolean('active')->default(true);
            $t->unique(['panel', 'subject', 'code']);
        });
        Schema::create('vma_user_roles', function (Blueprint $t) {
            $t->foreignId('role_id')->constrained('vma_roles')->cascadeOnDelete();
            $t->string('account', 100);
            $t->primary(['account', 'role_id']);
        });
        Schema::create('vma_role_permissions', function (Blueprint $t) {
            $t->foreignId('role_id')->constrained('vma_roles')->cascadeOnDelete();
            $t->string('permission', 150);
            $t->primary(['role_id', 'permission']);
        });
        Schema::create('vma_events', function (Blueprint $t) {
            $t->id();
            $t->uuid('trace')->index();
            $t->string('panel', 48);
            $t->string('account', 100)->nullable();
            $t->string('subject', 100)->nullable();
            $t->string('endpoint');
            $t->string('permission', 150)->nullable();
            $t->string('method', 10);
            $t->ipAddress('ip')->nullable();
            $t->unsignedSmallInteger('status');
            $t->string('reason', 64);
            $t->timestamp('created_at');
        });
    }

    public function down(): void
    {
        foreach (['vma_events', 'vma_role_permissions', 'vma_user_roles', 'vma_roles'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
