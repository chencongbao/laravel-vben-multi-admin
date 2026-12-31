<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vma_recovery', function (Blueprint $t) {
            $t->char('principal', 64)->primary();
            $t->char('digest', 64);
            $t->unsignedBigInteger('expires')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vma_recovery');
    }
};
