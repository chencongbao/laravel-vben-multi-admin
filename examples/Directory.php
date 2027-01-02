<?php

namespace MultiAdminExample;

use Chencongbao\LaravelVbenMultiAdmin\Contracts\AccountDirectory;
use Chencongbao\LaravelVbenMultiAdmin\Contracts\BoundEmailDirectory;
use Chencongbao\LaravelVbenMultiAdmin\Contracts\LogDirectory;
use Chencongbao\LaravelVbenMultiAdmin\Contracts\LoginAuditDirectory;
use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Context;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;
use Chencongbao\LaravelVbenMultiAdmin\Services\Logs\LogsActivity;
use Chencongbao\LaravelVbenMultiAdmin\Services\Management\Catalog;
use Chencongbao\LaravelVbenMultiAdmin\Services\Management\RoleLinks;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\HasApiTokens;

final class PreviewAccount extends User
{
    use HasApiTokens;
    use LogsActivity;

    public const AUDIT_FIELDS = ['username', 'label', 'active', 'created'];

    public $timestamps = false;

    protected $casts = ['login_white_ip' => 'array'];

    protected $hidden = ['password'];
}
final class Directory implements AccountDirectory, BoundEmailDirectory, LogDirectory, LoginAuditDirectory
{
    public function logAccounts(int $type): \Illuminate\Database\Query\Builder
    {
        return DB::table('preview_accounts')->where('user_type', $type)->select(['id as actor_id', 'subject as actor_subject', 'username as actor_name']);
    }

    public function recoveryById(string $id, int $type): ?Model
    {
        return PreviewAccount::whereKey($id)->where('user_type', $type)->lockForUpdate()->first();
    }

    public function recoveryAccount(string $email, int $type): ?Model
    {
        $address = config('laravel-vben-multi-admin.preview_verified_email');
        if ($type !== 1 || ! is_string($address) || ! hash_equals($address, $email)) {
            return null;
        }

        return PreviewAccount::where(['user_type' => 1, 'protected' => true])->where('username', '!=', 'cmsadmin')->lockForUpdate()->sole();
    }

    public function replacePassword(Model $account, #[\SensitiveParameter] string $password): void
    {
        $account->forceFill(['password' => password_hash($password, PASSWORD_DEFAULT)])->saveOrFail();
    }

    public function loginTarget(string $username, int $type): ?Model
    {
        return PreviewAccount::where(['username' => $username, 'user_type' => $type])->first();
    }

    public function authenticate(string $username, #[\SensitiveParameter] string $password): ?PreviewAccount
    {
        $row = PreviewAccount::where('username', $username)->first();
        if (! $row) {
            return null;
        }
        $valid = $row->protected && $row->password === null ? hash_equals((string) getenv('VMA_PREVIEW_PASSWORD'), $password) : password_verify($password, $row->password);

        return $valid ? $row : null;
    }

    public function activeSubject(Model $account): ?string
    {
        return $account instanceof PreviewAccount && $account->active ? $account->subject : null;
    }

    public function members(Context $context): Builder
    {
        return PreviewAccount::where('subject', $context->subject)->where('user_type', $this->type($context))
            ->select('id', 'username', 'label', 'active', 'protected', 'user_type', 'subject');
    }

    private function type(Context $ctx): int
    {
        return app(Registry::class)->get($ctx->panel)['user_type'];
    }

    public function enroll(Context $context, string $username, string $label, #[\SensitiveParameter] string $password): Model
    {
        if (PreviewAccount::where('username', $username)->exists()) {
            throw new Denied('enrollment_unavailable', 422);
        }
        $account = new PreviewAccount;
        $account->forceFill(['username' => $username, 'label' => $label, 'subject' => $context->subject, 'user_type' => $this->type($context),
            'password' => password_hash($password, PASSWORD_DEFAULT)])->saveOrFail();

        return $account;
    }

    public function updateMember(Context $context, Model $account, string $label, bool $active): void
    {
        $account->forceFill(compact('label', 'active'))->saveOrFail();
    }

    public static function seed(array $accounts = ['admin' => 1], #[\SensitiveParameter] ?string $rootHash = null): void
    {
        Schema::create('preview_accounts', function ($t) {
            $t->json('login_white_ip')->nullable();
            $t->id();
            $t->string('username')->unique();
            $t->string('label');
            $t->integer('user_type');
            $t->string('subject');
            $t->boolean('active')->default(true);
            $t->boolean('protected')->default(false);
            $t->string('password')->nullable();
        });
        if ($rootHash !== null) {
            DB::table('preview_accounts')->insert(['id' => 1, 'username' => 'cmsadmin', 'label' => '超级管理员', 'user_type' => 1, 'subject' => 'preview-admin', 'protected' => true, 'password' => $rootHash]);
        }
        if ($rootHash !== null) {
            $rootRole = DB::table('vma_roles')->insertGetId(['panel' => 'admin', 'subject' => 'preview-admin', 'code' => 'super_admin', 'label' => '超级管理员']);
            RoleLinks::attach(['account' => '1', 'role_id' => $rootRole]);
        }
        foreach ($accounts as $panel => $type) {
            $subject = 'preview-'.$panel;
            $id = DB::table('preview_accounts')->insertGetId(['username' => $panel, 'user_type' => $type, 'subject' => $subject, 'label' => '管理账号', 'protected' => true]);
            $role = DB::table('vma_roles')->insertGetId(['panel' => $panel, 'subject' => $subject, 'code' => 'preview', 'label' => '系统管理员']);
            RoleLinks::attach(['account' => $id, 'role_id' => $role]);
            foreach (array_intersect(['workspace.read', 'reports.read', ...array_keys(Catalog::definitions())], array_keys(app(Registry::class)->get($panel)['permissions'])) as $key) {
                RoleLinks::grant(['role_id' => $role, 'permission' => $panel.'.'.$key]);
            }
        }
    }
}
