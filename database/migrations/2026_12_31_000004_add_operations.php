<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vma_workspace_settings', function (Blueprint $t) {
            $t->char('scope', 64)->primary();
            $t->string('welcome', 64);
            $t->unsignedSmallInteger('page_size');
        });
        Schema::create('vma_dictionary', function (Blueprint $t) {
            $t->id();
            $t->char('scope', 64);
            $t->string('category', 32);
            $t->string('code', 32);
            $t->string('label', 64);
            $t->boolean('active');
            $t->unsignedInteger('position');
            $t->unique(['scope', 'category', 'code']);
        });
    }

    public function down(): void
    {
        foreach (['vma_dictionary', 'vma_workspace_settings'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
