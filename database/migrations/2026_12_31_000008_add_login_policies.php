<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vma_login_policies', function (Blueprint $t) {
            $t->string('scope', 64)->primary();
            $t->uuid('version');
            $t->longText('content');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vma_login_policies');
    }
};
