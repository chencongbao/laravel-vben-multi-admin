<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vma_smtp', function (Blueprint $t) {
            $t->char('scope', 64)->primary();
            $t->text('config');
        });
        Schema::create('vma_mailboxes', function (Blueprint $t) {
            $t->char('scope', 64);
            $t->string('account', 64);
            $t->char('lookup', 64)->nullable()->unique();
            $t->text('verified')->nullable();
            $t->timestamp('verified_at')->nullable();
            $t->text('pending')->nullable();
            $t->char('digest', 64)->nullable();
            $t->unsignedBigInteger('expires')->nullable()->index();
            $t->primary(['scope', 'account']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vma_mailboxes');
        Schema::dropIfExists('vma_smtp');
    }
};
