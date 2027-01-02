<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $t) {
                $t->id();
                $t->string('name');
                $t->string('email')->nullable()->unique();
                $t->timestamp('email_verified_at')->nullable();
                $t->string('password');
                $t->rememberToken();
                $t->timestamps();
            });
        }
        if (DB::table('users')->exists()) {
            throw new RuntimeException('Map existing host identities before enabling panel users.');
        }
        Schema::table('users', fn (Blueprint $t) => $t->renameColumn('name', 'nickname'));
        Schema::table('users', function (Blueprint $t) {
            $t->string('email')->nullable()->change();
            $t->string('username', 64)->unique();
            $t->unsignedSmallInteger('user_type');
            $t->string('subject', 128);
            $t->boolean('status')->default(false);
            $t->index(['user_type', 'subject', 'status']);
            $t->string('avatar', 500)->nullable();
            $t->string('mobile', 32)->nullable();
            $t->timestamp('mobile_verified_at')->nullable();
            $t->timestamp('password_changed_at')->nullable();
            $t->string('last_login_ip', 45)->nullable();
            $t->timestamp('last_login_at')->nullable();
            $t->json('login_white_ip')->nullable();
        });
        Schema::create('admin_users', function (Blueprint $t) {
            $t->foreignId('user_id')->primary()->constrained('users')->restrictOnDelete();
            $t->string('organization_id', 128)->index();
            $t->string('real_name', 100)->nullable();
            $t->unsignedBigInteger('department_id')->nullable();
            $t->string('employee_no', 64)->nullable();
            $t->string('remark', 500)->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        if (DB::table('users')->exists()) {
            throw new RuntimeException('Restore the coordinated backup to avoid losing identities.');
        }
        Schema::drop('admin_users');
        Schema::table('users', function (Blueprint $t) {
            $t->dropIndex(['user_type', 'subject', 'status']);
            $t->dropUnique(['username']);
            $t->dropColumn(['username', 'user_type', 'subject', 'status', 'avatar', 'mobile', 'mobile_verified_at', 'password_changed_at', 'last_login_ip', 'last_login_at', 'login_white_ip']);
            $t->string('email')->nullable(false)->change();
        });
        Schema::table('users', fn (Blueprint $t) => $t->renameColumn('nickname', 'name'));
    }
};
