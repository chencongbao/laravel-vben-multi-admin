<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vma_user_preferences', function (Blueprint $table) {
            $table->char('owner', 64);
            $table->string('page_key', 128);
            $table->json('columns');
            $table->unsignedInteger('revision');
            $table->timestamp('updated_at');
            $table->primary(['owner', 'page_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vma_user_preferences');
    }
};
