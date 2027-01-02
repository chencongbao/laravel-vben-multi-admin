<?php

use Chencongbao\LaravelVbenMultiAdmin\Migrations\ExactIdentifiers;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../support/ExactIdentifiers.php';

return new class extends Migration
{
    public function up(): void
    {
        DB::table('admin_users as a')->join('users as u', 'u.id', '=', 'a.user_id')
            ->select('a.user_id', 'a.organization_id', 'u.subject')->orderBy('a.user_id')
            ->chunk(500, function ($rows) {
                foreach ($rows as $row) {
                    if ($row->organization_id !== $row->subject) {
                        throw new RuntimeException("Admin organization mismatch for user {$row->user_id}.");
                    }
                }
            });
        ExactIdentifiers::apply([
            'users' => 'username subject',
            'admin_users' => 'organization_id',
            'personal_access_tokens' => 'tokenable_type token',
        ]);
    }

    public function down(): void
    {
        ExactIdentifiers::rollback();
    }
};
