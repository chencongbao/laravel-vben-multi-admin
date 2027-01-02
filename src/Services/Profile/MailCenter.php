<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Profile;

use Chencongbao\LaravelVbenMultiAdmin\Contracts\AccountDirectory;
use Chencongbao\LaravelVbenMultiAdmin\Contracts\BoundEmailDirectory;
use Chencongbao\LaravelVbenMultiAdmin\Contracts\IdentityProvider;
use Chencongbao\LaravelVbenMultiAdmin\Contracts\PanelUserDirectory;
use Chencongbao\LaravelVbenMultiAdmin\Http\Requests\Profile\ProfileRequest;
use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Chencongbao\LaravelVbenMultiAdmin\Messages;
use Chencongbao\LaravelVbenMultiAdmin\Models;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Context;
use Chencongbao\LaravelVbenMultiAdmin\Services\Management\Catalog;
use Chencongbao\LaravelVbenMultiAdmin\Services\Settings\MailGuard;
use Chencongbao\LaravelVbenMultiAdmin\Services\Settings\PanelMailer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final class MailCenter
{
    public static function lookup(string $panel, string $email): string
    {
        return hash_hmac('sha256', $panel.':'.strtolower(trim($email)), app('encrypter')->getKey());
    }

    private static function mask(?string $encrypted): ?string
    {
        if (! $encrypted) {
            return null;
        }
        [$local,$domain] = explode('@', Crypt::decryptString($encrypted), 2);

        return mb_substr($local, 0, 1).'***@'.$domain;
    }

    public static function status(string $scope, string $account): array
    {
        return self::statuses($scope, [$account])[$account];
    }

    public static function statuses(string $scope, array $accounts): array
    {
        $rows = Models\Profile\Mailbox::query()->toBase()->where('scope', $scope)->whereIn('account', $accounts)->get()->keyBy('account');
        $result = [];
        foreach ($accounts as $account) {
            $result[$account] = self::summary($rows->get($account));
        }

        return $result;
    }

    private static function summary(?object $row): array
    {

        return ['email' => self::mask($row->verified ?? null), 'pending' => ($row->expires ?? 0) > now()->timestamp ? self::mask($row->pending) : null, 'verified_at' => $row->verified_at ?? null];
    }

    public static function handle(Request $request, Context $ctx, IdentityProvider $identity, Factors $factor, string $endpoint, array &$event, array &$details): array
    {
        [, $resource,$action] = explode('/', $endpoint);
        $scope = Catalog::scope($ctx->panel, $ctx->subject);
        $can = fn ($key) => in_array($ctx->panel.'.manage.'.$key, $ctx->permissions, true);
        $event['permission'] = $ctx->panel.'.self.mailbox.'.$action;
        if (! $identity instanceof BoundEmailDirectory) {
            throw new Denied('mailbox_unavailable', 503);
        }
        $data = ProfileRequest::check($request, $endpoint);
        $config = PanelMailer::deliveryConfig($scope);
        $version = hash('sha256', json_encode([$resource, $ctx, Catalog::revision($scope)], JSON_THROW_ON_ERROR));
        if ($action === 'read') {
            $details['count'] = 1;

            return ['version' => $version, 'enabled' => $config['enabled'] ?? false] + self::status($scope, $ctx->account);
        }
        if (! hash_equals($version, $data['version'])) {
            throw new Denied('stale_form', 409);
        }
        $account = (string) ($data['id'] ?? $ctx->account);
        $details += ['target' => $account, 'reason' => $data['reason']];
        if ($account !== $ctx->account) {
            $event['permission'] = $ctx->panel.'.manage.users.invite';
            if ($action !== 'send' || ! $can('users.read') || ! $can('users.invite') || ! $identity instanceof AccountDirectory) {
                throw new Denied('missing_permission');
            }
            $target = $identity->members($ctx)->whereKey($account)->lockForUpdate()->first();
            if (! $target || ! $target->getAttribute('active') || $target->getAttribute('protected')) {
                throw new Denied('unavailable_member');
            }
        }
        if ($action === 'verify') {
            MailGuard::reauthenticate($scope, $ctx, $factor, $identity, $data);
        }
        if (! $config || ! $config['enabled']) {
            throw new Denied('smtp_unavailable', 409);
        }
        $key = compact('scope', 'account');
        $row = Models\Profile\Mailbox::query()->toBase()->where($key)->lockForUpdate()->first();
        if ($action === 'verify') {
            if (! $row || ! $row->pending || $row->expires <= now()->timestamp || ! hash_equals($row->digest, self::lookup($scope, $account.':'.$data['code']))) {
                throw new Denied('invalid_email_code', 422);
            }
            $email = Crypt::decryptString($row->pending);
            if (! hash_equals($email, $data['email'])) {
                throw new Denied('invalid_email_code', 422);
            }
            $lookup = self::lookup($ctx->panel, $email);
            if (Models\Profile\Mailbox::query()->toBase()->where('lookup', $lookup)->exists()) {
                throw new Denied('email_unavailable', 422);
            }
            $member = $identity->recoveryById($account, (int) $details['user_type']);
            if (! $member || $identity->activeSubject($member) !== $ctx->subject) {
                throw new Denied('invalid_member');
            }
            if ($identity instanceof PanelUserDirectory) {
                $identity->saveVerifiedEmail($member, $email);
            }
            $principal = hash('sha256', json_encode([$ctx->panel, $ctx->subject, $member->getMorphClass(), (string) $member->getKey()], JSON_THROW_ON_ERROR));
            Models\Auth\Recovery::query()->toBase()->where('principal', $principal)->delete();
            Models\Profile\Mailbox::query()->toBase()->where($key)->update(['lookup' => $lookup, 'verified' => $row->pending, 'verified_at' => now()->utc(), 'pending' => null, 'expires' => null, 'digest' => null]);
        } else {
            MailGuard::throttle($scope, $ctx, $data['email']);
            if ($row?->verified && $account !== $ctx->account) {
                throw new Denied('owner_only');
            }
            $code = (string) random_int(10000000, 99999999);
            Models\Profile\Mailbox::query()->toBase()->updateOrInsert($key, ['pending' => Crypt::encryptString($data['email']), 'expires' => now()->addMinutes(10)->timestamp, 'digest' => self::lookup($scope, $account.':'.$code)]);
            $title = Messages::get('verifyTitle');
            $body = Messages::get('verifyBody', ['code' => $code]);
            $delivery = fn () => app(PanelMailer::class)->send($config, $data['email'], $title, $body);
        }
        DB::table('vma_revisions')->where('scope', $scope)->increment('revision');

        return ['ok' => true, 'delivery' => $delivery ?? null];
    }
}
