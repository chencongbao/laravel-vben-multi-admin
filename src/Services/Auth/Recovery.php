<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Auth;

use Chencongbao\LaravelVbenMultiAdmin\Contracts\BoundEmailDirectory;
use Chencongbao\LaravelVbenMultiAdmin\Contracts\IdentityProvider;
use Chencongbao\LaravelVbenMultiAdmin\Contracts\RecoveryDirectory;
use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Chencongbao\LaravelVbenMultiAdmin\Messages;
use Chencongbao\LaravelVbenMultiAdmin\Models;
use Chencongbao\LaravelVbenMultiAdmin\Services\Management\Catalog;
use Chencongbao\LaravelVbenMultiAdmin\Services\Profile\MailCenter;
use Chencongbao\LaravelVbenMultiAdmin\Services\Settings\PanelMailer;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

final class Recovery
{
    public static function handle(IdentityProvider $directory, array $panel, string $endpoint, array $data, array &$event, array &$details): array
    {
        $send = $endpoint === 'password/request';
        $email = trim($data['email']);
        $bucket = 'vma:'.$panel['id'].':'.$endpoint.':'.hash('sha256', strtolower($email));
        if (! RateLimiter::attempt($bucket, $send ? 1 : 5, fn () => true, 60)) {
            throw new Denied('rate_limited', 429);
        }
        if (! $directory instanceof RecoveryDirectory) {
            throw new Denied('recovery_unavailable', 503);
        }
        $lookup = MailCenter::lookup($panel['id'], $email);
        $bound = Models\Profile\Mailbox::query()->toBase()->where('lookup', $lookup)->lockForUpdate()->first();
        if ($bound) {
            $user = $directory instanceof BoundEmailDirectory ? $directory->recoveryById($bound->account, $panel['user_type']) : null;
            $email = Crypt::decryptString($bound->verified);
        } else {
            $user = $directory->recoveryAccount($email, $panel['user_type']);
        }
        $subject = $user && (int) $user->getAttribute('user_type') === $panel['user_type'] ? $directory->activeSubject($user) : null;
        $scope = Catalog::scope($panel['id'], $subject ?? '');
        if (($bound && $bound->scope !== $scope) || (! $bound && $user && Models\Profile\Mailbox::query()->toBase()->where(['scope' => $scope, 'account' => (string) $user->getKey()])->whereNotNull('verified')->exists())) {
            $user = null;
        }
        if ($send) {
            $config = PanelMailer::deliveryConfig($scope);
            $mailer = config('mail.default');
            $transport = config("mail.mailers.$mailer.transport");
            $hostMail = in_array($transport, ['smtp', 'ses', 'ses-v2', 'postmark', 'resend', 'mailgun', 'sendmail'], true) || (app()->runningUnitTests() && $transport === 'array');

            if ($config ? ! $config['enabled'] : ! $hostMail) {
                return [200, 'recovery_requested', ['ok' => true]];
            }
        }
        if (! $user || ! $user->exists || ! trim((string) $subject)) {
            if ($send) {
                return [200, 'recovery_requested', ['ok' => true]];
            }
            throw new Denied('invalid_recovery', 422);
        }
        $event['subject'] = $subject;
        $details['target_account'] = (string) $user->getKey();
        $details['user_type'] = $panel['user_type'];
        $principal = hash('sha256', json_encode([$panel['id'], $subject, $user->getMorphClass(), (string) $user->getKey()], JSON_THROW_ON_ERROR));
        $rows = Models\Auth\Recovery::query()->toBase()->where('principal', $principal);
        $hash = fn ($code) => hash('sha256', json_encode([$principal, $email, $user->getAttribute('password'), $code], JSON_THROW_ON_ERROR));
        if ($send) {
            $code = bin2hex(random_bytes(16));
            Models\Auth\Recovery::query()->toBase()->updateOrInsert(['principal' => $principal], ['digest' => $hash($code), 'expires' => now()->addMinutes(15)->timestamp]);
            $trace = $event['trace'];
            $language = Messages::locale();
            DB::afterCommit(fn () => \Illuminate\Support\defer(function () use ($email, $code, $panel, $trace, $config, $language) {
                try {
                    if ($config) {
                        app(PanelMailer::class)->send($config, $email, $panel['name'].' · '.Messages::get('resetTitle', [], $language), Messages::get('resetBody', [], $language)."\n".$code);

                        return;
                    }
                    Mail::to($email)->send(new RecoveryMail($panel['name'], $code, $language));
                } catch (Throwable) {
                    error_log('Multi-admin recovery delivery failed '.$trace);
                }
            }));

            return [200, 'recovery_requested', ['ok' => true]];
        }
        $row = $rows->lockForUpdate()->first();
        if (! $row || $row->expires <= now()->timestamp || ! hash_equals($row->digest, $hash($data['code']))) {
            throw new Denied('invalid_recovery', 422);
        }
        if ($rows->delete() !== 1) {
            throw new Denied('invalid_recovery', 422);
        }
        $directory->replacePassword($user, $data['password']);
        $tokens = AccountTokens::query($user)->where('name', 'like', 'multi-admin:%');
        Models\Management\Device::query()->toBase()->whereIn('token_id', (clone $tokens)->select('id'))->delete();
        $details['revoked'] = $tokens->delete();

        return [200, 'password_recovered', ['ok' => true]];
    }
}
