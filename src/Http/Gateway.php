<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http;

use Chencongbao\Foundation\Contracts\ClientIpResolver;
use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Chencongbao\LaravelVbenMultiAdmin\Messages;
use Chencongbao\LaravelVbenMultiAdmin\Panel\PanelContext;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;
use Chencongbao\LaravelVbenMultiAdmin\Services\Auth\CaptchaTrigger;
use Chencongbao\LaravelVbenMultiAdmin\Services\Auth\IdentityResolver;
use Chencongbao\LaravelVbenMultiAdmin\Services\Auth\LoginPipeline;
use Chencongbao\LaravelVbenMultiAdmin\Services\Auth\LoginPolicyHooks;
use Chencongbao\LaravelVbenMultiAdmin\Services\Auth\SessionAuthenticator;
use Chencongbao\LaravelVbenMultiAdmin\Services\Logs\ActivityJournal;
use Chencongbao\LaravelVbenMultiAdmin\Services\Logs\Audit;
use Chencongbao\LaravelVbenMultiAdmin\Services\Management\Catalog;
use Chencongbao\LaravelVbenMultiAdmin\Services\Management\PlatformConfiguration;
use Chencongbao\LaravelVbenMultiAdmin\Services\Security\RequestProtection;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

final class Gateway
{
    public function __construct(private Registry $registry, private IdentityResolver $resolver, private RequestProtection $security) {}

    public function __invoke(Request $request, string $panelId, string $endpoint, Closure|LoginPolicyHooks|null $handler): JsonResponse
    {
        $panel = $this->registry->get($panelId);
        $trace = (string) Str::uuid();
        $clientIp = app(ClientIpResolver::class)->resolve($request)->ip;
        $event = ['trace' => $trace, 'panel' => $panelId, 'endpoint' => $endpoint, 'method' => $request->method(), 'ip' => $clientIp];
        $start = hrtime(true);
        $details = ['device' => hash('sha256', (string) $request->userAgent())];
        $audit = function (int $status, string $reason) use (&$event, &$details, $start) {
            Audit::record($event, $details, $start, $status, $reason);
        };
        $browser = $request->headers->has('X-VMA-Session');
        $cookie = null;
        try {
            $this->security->check($request, $panel, $event, $details);
            [$status,$data,$reason] = DB::transaction(function () use ($panel, $request, $endpoint, $handler, &$event, &$details, $audit, $browser, &$cookie, $start) {
                // Lock before the first consistent read, so a queued writer sees the latest grants.
                if ((str_starts_with($endpoint, 'manage/') || str_starts_with($endpoint, 'business/')) && $request->isMethod('post')) {
                    Catalog::lock(hash('sha256', 'write:'.$panel['id']));
                    $target = $request->header('X-VMA-Target');
                    if ($panel['id'] === 'admin' && is_string($target) && $target !== 'admin' && isset($this->registry->all()[$target])) {
                        Catalog::lock(hash('sha256', 'write:'.$target));
                    }
                }
                [$status,$reason,$data] = $this->dispatch($request, $panel, $endpoint, $handler, $event, $details);
                // Commit the device revocation before returning the authentication failure.
                if ($status === 401 && $reason === 'session_ip_changed') {
                    $audit($status, $reason);

                    return [$status, null, $reason];
                }
                if ($status !== 200) {
                    throw new Denied($reason, $status);
                }
                if ($browser && $endpoint === 'login' && isset($data['token'])) {
                    $nonce = bin2hex(random_bytes(32));
                    $cookie = BrowserSession::issue($request, $panel, $data['token'], $nonce, $request->json('username'));
                    unset($data['token']);
                    $data['session_key'] = $nonce;
                } elseif ($browser && in_array($endpoint, ['logout', 'security/password', 'security/confirm', 'security/disable'], true)) {
                    $cookie = BrowserSession::cookie($request, $panel);
                }
                $request->attributes->get(ActivityJournal::class)?->flush($event, $details, $start);
                $request->attributes->remove(ActivityJournal::class);
                $audit(200, $reason);
                CaptchaTrigger::record($event, $request->attributes->get('vma.policy'), $reason);

                return [200, $data, $reason];
            });
            if (in_array($endpoint, ['manage/mailbox/send', 'manage/smtp/test'], true) && ($data['delivery'] ?? null) instanceof Closure) {
                $delivery = $data['delivery'];
                unset($data['delivery']);
                $details['parent_trace'] = $event['trace'];
                $event['trace'] = (string) Str::uuid();
                $event['endpoint'] .= '/delivery';
                try {
                    $delivery();
                } catch (Throwable) {
                    throw new Denied('smtp_failed', 502);
                }
                $audit(200, 'smtp_accepted');
            }
        } catch (Throwable $exception) {
            $request->attributes->remove(ActivityJournal::class);
            unset($details['before'], $details['after'], $details['model_activity'], $details['action'], $details['note']);
            $status = $exception instanceof Denied ? $exception->getCode() : 503;
            $data = null;
            $reason = $exception instanceof Denied ? $exception->getMessage() : 'execution_failed';
            try {
                CaptchaTrigger::record($event, $request->attributes->get('vma.policy'), $reason);
                $this->security->denied($event, $details, $reason, $status, $audit);
            } catch (Throwable) {
                $status = 503;
                error_log('Multi-admin audit unavailable '.$trace);
            }
            if ($status === 503) {
                error_log('Multi-admin request failed '.$trace.' '.$exception::class);
            }
        }

        if ($status !== 200) {
            $data = ['message' => Messages::error($status), 'trace' => $trace];
            if ($status === 401 && in_array($reason ?? '', ['session_ip_changed', 'session_replaced'], true)) {
                $data['code'] = $reason;
                $data['message'] = Messages::get($reason);
            }
            if ($status === 403 && $reason === 'binding_ip_required') {
                $data['code'] = $reason;
                $data['message'] = Messages::get($reason);
            }
            if ($endpoint === 'blacklist/block' && (
                ($status === 422 && $reason === 'self_block') ||
                ($status === 409 && $reason === 'already_blocked')
            )) {
                $data['code'] = $reason;
                $data['message'] = Messages::get($reason);
            }
        }
        $response = response()->json($data, $status)
            ->header('Content-Language', Messages::locale())->header('X-Request-Id', $trace)->header('Cache-Control', 'no-store');
        if ($status === 200 && $cookie) {
            $response->headers->setCookie($cookie);
        }

        return $response;
    }

    private function dispatch(Request $request, array $panel, string $endpoint, Closure|LoginPolicyHooks|null $handler, array &$event, array &$details): array
    {

        $identity = $this->resolver->forPanel($panel);
        if ($endpoint === 'login') {
            if (! $handler instanceof LoginPolicyHooks) {
                throw new Denied('unregistered');
            }

            return (new LoginPipeline($identity, $handler))->run($request, $panel, $event, $details);
        }
        $session = (new SessionAuthenticator($identity))->authenticate($request, $panel, $endpoint, $event, $details);
        if (is_array($session)) {
            return $session;
        }

        if (! $handler instanceof Closure) {
            return [403, 'unregistered', null];
        }
        $access = PanelAccess::resolve($this->registry, $session, $request, $panel, $endpoint, $event, $details);
        $current = $request->attributes->get(PanelContext::class);
        $request->attributes->set(PanelContext::class, $current->authenticated($access->context, $session->superAdmin, $access->roleCodes));
        $call = new PanelCall($request, $endpoint, $session, $access, $this->registry, $identity);

        $call = PlatformConfiguration::scope($call, $details);
        $request->attributes->set(ActivityJournal::class, new ActivityJournal($access->context, (int) $call->access->panel['user_type'], $call->access->context));

        return $handler($call, $event, $details);
    }
}
