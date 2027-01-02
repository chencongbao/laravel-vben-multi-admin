<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Auth;

use Chencongbao\LaravelVbenMultiAdmin\Contracts\PanelUserDirectory;
use Chencongbao\LaravelVbenMultiAdmin\Enums\UserType;
use Chencongbao\LaravelVbenMultiAdmin\Installation\AdminSeeder;
use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Chencongbao\LaravelVbenMultiAdmin\Models\Management\User;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Context;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

final class PanelDirectory implements PanelUserDirectory
{
    public function supportsPanel(string $panel, int $type): bool
    {
        return $panel === 'admin' && $type === UserType::Admin->value;
    }

    /** @return Builder<User> */
    private function accounts(int $type): Builder
    {
        $users = User::panelClass()::where('user_type', UserType::Admin->value);
        if ($type !== UserType::Admin->value) {
            return $users->whereRaw('1=0');
        }

        return $users->whereExists(fn ($query) => $query->selectRaw('1')
            ->from('admin_users')
            ->whereColumn('admin_users.user_id', 'users.id')
            ->whereColumn('admin_users.organization_id', 'users.subject'));
    }

    public function logAccounts(int $type): \Illuminate\Database\Query\Builder
    {
        return $this->accounts($type)->toBase()->select(['id as actor_id', 'subject as actor_subject', 'username as actor_name']);
    }

    public function recoveryById(string $id, int $type): ?Model
    {
        return $this->accounts($type)->whereKey($id)->where('status', true)->lockForUpdate()->first();
    }

    public function recoveryAccount(string $email, int $type): ?Model
    {
        return $this->accounts($type)->where('email', $email)->whereNotNull('email_verified_at')->where('status', true)->lockForUpdate()->first();
    }

    public function replacePassword(Model $account, #[\SensitiveParameter] string $password): void
    {
        $account->forceFill(['password' => bcrypt($password), 'password_changed_at' => now()])->saveOrFail();
    }

    public function loginTarget(string $username, int $type): ?Model
    {
        return $this->accounts($type)->where('username', $username)->first();
    }

    public function authenticate(string $username, #[\SensitiveParameter] string $password): ?User
    {
        $user = $this->accounts(1)->where('username', $username)->lockForUpdate()->first();

        return $user instanceof User && password_verify($password, $user->password) ? $user : null;
    }

    public function activeSubject(Model $account): ?string
    {
        if (! $account instanceof User || $account::class !== User::panelClass() || ! $account->status || $account->user_type !== 1) {
            return null;
        }
        $owner = $account->adminUser()->value('organization_id');

        return $owner !== null && $owner === $account->subject ? $owner : null;
    }

    private function check(Context $ctx): void
    {
        if ($ctx->panel !== 'admin' || app(Registry::class)->get($ctx->panel)['user_type'] !== 1) {
            throw new Denied('invalid_member');
        }
    }

    public function members(Context $context): Builder
    {
        $this->check($context);

        return $this->accounts(UserType::Admin->value)
            ->where('subject', $context->subject)
            ->select(['id', 'username', 'nickname', 'status', 'user_type', 'subject', 'login_white_ip']);
    }

    public function enroll(Context $context, string $username, string $label, #[\SensitiveParameter] string $password): Model
    {
        $this->check($context);
        if (! DB::transactionLevel() || in_array(strtolower($username), AdminSeeder::ACCOUNTS, true)
            || User::panelClass()::where('username', $username)->exists()) {
            throw new Denied('enrollment_unavailable', 422);
        }
        $class = User::panelClass();
        $u = new $class;
        $u->forceFill(['username' => $username, 'nickname' => $label, 'password' => bcrypt($password), 'status' => true, 'user_type' => 1, 'subject' => $context->subject])->saveOrFail();
        if ($u->id <= 2) {
            throw new Denied('reserved_account');
        }
        $u->adminUser()->forceCreate(['organization_id' => $context->subject]);

        return $u;
    }

    public function updateMember(Context $context, Model $account, string $label, bool $active): void
    {
        if ($account->getAttribute('protected') || ! $this->members($context)->whereKey($account->getKey())->exists()) {
            throw new Denied('member_protected');
        }
        $account->forceFill(['nickname' => $label, 'status' => $active])->saveOrFail();
    }

    public function saveAllowlist(Context $ctx, Model $user, array $ips): void
    {
        if (! $this->members($ctx)->whereKey($user->getKey())->exists()) {
            throw new Denied('invalid_member');
        }
        $user->forceFill(['login_white_ip' => $ips ?: null])->saveOrFail();
    }

    public function recordLogin(Model $user, ?string $ip): void
    {
        $user->forceFill(['last_login_ip' => $ip, 'last_login_at' => now()->utc()])->saveOrFail();
    }

    public function saveVerifiedEmail(Model $user, string $email): void
    {
        if (User::panelClass()::where('email', $email)->whereKeyNot($user->getKey())->exists()) {
            throw new Denied('email_unavailable', 422);
        }
        $user->forceFill(['email' => $email, 'email_verified_at' => now()->utc()])->saveOrFail();
    }
}
