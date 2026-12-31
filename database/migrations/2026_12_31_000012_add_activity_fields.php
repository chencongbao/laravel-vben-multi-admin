<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vma_events', function (Blueprint $t) {
            $t->string('log_name', 32)->nullable();
            $t->string('event')->nullable();
            $t->text('description')->nullable();
            $t->char('object_key', 64)->nullable();
            $t->index(['object_key', 'id']);
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('vma_events')) {
            return;
        }
        Schema::table('vma_events', function (Blueprint $t) {
            $t->dropIndex(['object_key', 'id']);
            $t->dropColumn(['log_name', 'event', 'description', 'object_key']);
        });
    }
};
