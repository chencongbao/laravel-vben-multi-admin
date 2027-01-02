<?php

use Chencongbao\LaravelVbenMultiAdmin\Migrations\ExactIdentifiers;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/../support/ExactIdentifiers.php';

return new class extends Migration
{
    private const COLUMNS = [
        'vma_permissions' => ['http_method', 'http_path'],
        'vma_menus' => ['icon'],
    ];

    public function up(): void
    {
        // Check all targets before the first DDL statement. MySQL commits DDL independently.
        if (Schema::hasTable('vma_dictionary') && DB::table('vma_dictionary')->exists()) {
            throw new RuntimeException('Archive legacy dictionary rows before removing vma_dictionary.');
        }
        $remove = [];
        foreach (self::COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                if (! Schema::hasColumn($table, $column)) {
                    continue;
                }
                if (DB::table($table)->whereNotNull($column)->exists()) {
                    throw new RuntimeException("Review populated extension field $table.$column before cleanup.");
                }
                $remove[$table][] = $column;
            }
        }
        foreach ($remove as $table => $columns) {
            Schema::table($table, fn (Blueprint $schema) => $schema->dropColumn($columns));
        }
        Schema::dropIfExists('vma_dictionary');
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                if (! Schema::hasColumn($table, $column)) {
                    Schema::table($table, function (Blueprint $schema) use ($column) {
                        if ($column === 'http_path') {
                            $schema->text($column)->nullable();
                        } else {
                            $schema->string($column)->nullable();
                        }
                    });
                }
            }
        }
        if (! Schema::hasTable('vma_dictionary')) {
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
        ExactIdentifiers::apply(['vma_dictionary' => 'scope category code']);
    }
};
