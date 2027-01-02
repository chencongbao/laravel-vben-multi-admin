<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Profile;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Chencongbao\LaravelVbenMultiAdmin\Contracts\IdentityProvider;
use Chencongbao\LaravelVbenMultiAdmin\Contracts\RecoveryDirectory;
use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Chencongbao\LaravelVbenMultiAdmin\Models;
use Chencongbao\LaravelVbenMultiAdmin\Panel\SettingsScope;
use Chencongbao\LaravelVbenMultiAdmin\Services\Auth\AccountTokens;
use Chencongbao\LaravelVbenMultiAdmin\Services\Auth\LoginAllowlist;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

final class Factors
{
    private readonly object $row;

    private readonly string $principal;

    public function __construct(private Model $user, private array $panel, bool $login, bool $lock)
    {
        $this->principal = hash('sha256', json_encode([$user->getMorphClass(), (string) $user->getKey()], JSON_THROW_ON_ERROR));
        if ($login) {
            Models\Profile\Factor::query()->toBase()->insertOrIgnore(['principal' => $this->principal]);
        }
        $q = $this->query();
        if (! $login) {
            $q->select('*')->selectSub(Models\Settings\LoginPolicy::query()->select('content')
                ->where('scope', SettingsScope::forPanel($panel['id'])), 'login_policy');
        }
        $this->row = ($lock ? $q->lockForUpdate() : $q)->first() ?? throw new Denied('missing_factor_state', 401);
    }

    private function query()
    {
        return Models\Profile\Factor::query()->toBase()->where('principal', $this->principal);
    }

    public function revision(): int
    {
        return (int) $this->row->revision;
    }

    public function enabled(): bool
    {
        return $this->row->secret !== null;
    }

    public function required(): bool
    {
        $policy = json_decode($this->row->login_policy ?? '{}', true, 16, JSON_THROW_ON_ERROR);

        return $this->panel['require_totp'] || ($policy['require_totp'] ?? false);
    }

    public function limited(): bool
    {
        return ! $this->enabled() && $this->required();
    }

    private function verify(#[\SensitiveParameter] string $encrypted, #[\SensitiveParameter] string $code, int $last, int $status = 403): int
    {
        $counter = (new Google2FA)->verifyKeyNewer(Crypt::decryptString($encrypted), $code, $last, 1, intdiv(now()->timestamp, 30));
        if (! is_int($counter) || $counter <= $last) {
            throw new Denied('invalid_or_used_otp', $status);
        }

        return $counter;
    }

    public function login(#[\SensitiveParameter] ?string $code): void
    {
        if (! $this->enabled()) {
            return;
        }
        $counter = $this->verify($this->row->secret, $code ?? '', (int) $this->row->counter, 401);
        $this->query()->update(['counter' => $counter]);
    }

    public function reauthenticate(IdentityProvider $identity, #[\SensitiveParameter] array $data): void
    {
        $other = $identity->authenticate($data['login'], $data['password']);
        if (! $other || ! $this->user->is($other)) {
            throw new Denied('reauth_failed');
        }
        if ($this->enabled()) {
            $counter = $this->verify($this->row->secret, $data['otp'] ?? '', (int) $this->row->counter);
            $this->query()->update(['counter' => $counter]);
        }
    }

    public function handle(string $endpoint, #[\SensitiveParameter] array $input, Model $token, IdentityProvider $identity, array &$details): array
    {
        if ($endpoint === 'security/status') {
            return ['enabled' => $this->enabled(), 'required' => $this->required(), 'revision' => $this->revision()];
        }
        if ($endpoint !== 'security/confirm') {
            if ($input['revision'] !== $this->revision()) {
                throw new Denied('stale_factor', 409);
            }
            $other = $identity->authenticate($input['username'], $input['password']);
            if (! $other || ! $this->user->is($other)) {
                throw new Denied('reauth_failed');
            }
        }
        if ($endpoint === 'security/start') {
            return $this->begin((string) Str::uuid(), $token->getKey());
        }
        if ($endpoint === 'security/password') {
            if (! $identity instanceof RecoveryDirectory) {
                throw new Denied('password_unavailable', 503);
            }
            $encrypted = $this->row->secret;
            $counter = $this->enabled() ? $this->verify($encrypted, $input['otp'] ?? '', (int) $this->row->counter) : 0;
            $identity->replacePassword($this->user, $input['new_password']);
            $details['password_changed'] = true;
        } elseif ($endpoint === 'security/confirm') {
            if ($this->enabled() || ! $this->row->pending || $this->row->challenge !== $input['challenge'] ||
                (string) $this->row->pending_token !== (string) $token->getKey() || $this->row->deadline <= now()->timestamp) {
                throw new Denied('challenge_expired', 409);
            }
            $encrypted = $this->row->pending;
            $counter = $this->verify($encrypted, $input['otp'], 0);
        } elseif ($endpoint === 'security/disable') {
            if (! $this->enabled() || $this->required()) {
                throw new Denied('factor_required');
            }
            $this->verify($this->row->secret, $input['otp'], (int) $this->row->counter);
            $encrypted = null;
            $counter = 0;
        } else {
            throw new Denied('unknown_operation');
        }
        $this->store($encrypted, $counter, $details);

        return ['reauthenticate' => true];
    }

    public function requireBindingIp(?string $ip): void
    {
        $entries = $this->user->getAttribute('login_white_ip');
        if (! $entries || ! LoginAllowlist::allows($entries, $ip)) {
            throw new Denied('binding_ip_required', 403);
        }
    }

    public function beginLogin(string $ticket): array
    {
        $result = $this->begin($this->challengeId($ticket), null);
        unset($result['challenge']);

        return $result + ['otp_challenge' => $ticket];
    }

    private function challengeId(string $ticket): string
    {
        return substr(hash('sha256', $this->panel['id'].':'.$ticket), 0, 36);
    }

    private function begin(string $challenge, ?int $tokenId): array
    {
        if ($this->enabled()) {
            throw new Denied('already_bound', 409);
        }
        $google = new Google2FA;
        $secret = $google->generateSecretKey(32);
        $uri = $google->getQRCodeUrl(config('app.name', 'Vben').' '.$this->panel['id'], 'ID '.$this->user->getKey(), $secret);
        $svg = (new Writer(new ImageRenderer(new RendererStyle(240), new SvgImageBackEnd)))->writeString($uri);

        $this->query()->update(['pending' => Crypt::encryptString($secret), 'pending_token' => $tokenId,
            'challenge' => $challenge, 'deadline' => now()->addMinutes(5)->timestamp]);

        return ['qr' => 'data:image/svg+xml;base64,'.base64_encode($svg), 'challenge' => $challenge, 'expires_in' => 300];

    }

    public function confirmLogin(string $ticket, #[\SensitiveParameter] string $code, array &$details): void
    {
        if (! $this->limited() || ! $this->row->pending || $this->row->pending_token !== null ||
            $this->row->challenge !== $this->challengeId($ticket) || $this->row->deadline <= now()->timestamp) {
            throw new Denied('challenge_expired', 409);
        }
        $counter = $this->verify($this->row->pending, $code, 0, 401);
        $this->store($this->row->pending, $counter, $details);
    }

    private function store(#[\SensitiveParameter] ?string $encrypted, int $counter, array &$details): void
    {
        $details += ['before' => ['totp' => $this->enabled()], 'after' => ['totp' => $encrypted !== null]];
        $this->query()->update(['secret' => $encrypted, 'counter' => $counter, 'revision' => $this->revision() + 1,
            'pending' => null, 'pending_token' => null, 'deadline' => null, 'challenge' => null]);
        $tokens = AccountTokens::query($this->user)->where('name', 'like', 'multi-admin:%');
        Models\Management\Device::query()->toBase()->whereIn('token_id', (clone $tokens)->select('id'))->delete();
        $details['revoked'] = $tokens->delete();

    }
}
