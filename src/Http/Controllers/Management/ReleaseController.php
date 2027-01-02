<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Management;

use Chencongbao\LaravelVbenMultiAdmin\Frontend\Releases;
use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\PanelController;
use Chencongbao\LaravelVbenMultiAdmin\Http\PanelCall;
use Chencongbao\LaravelVbenMultiAdmin\Http\Requests\Management\ReleaseRequest;
use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Chencongbao\LaravelVbenMultiAdmin\Services\Management\ReleaseCenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

final class ReleaseController extends PanelController
{
    public function index(Request $request): JsonResponse
    {
        return $this->run($request, 'manage/panels/read', $this->handle(...));
    }

    public function publish(Request $request): JsonResponse
    {
        return $this->run($request, 'manage/panels/publish', $this->handle(...));
    }

    public function rollback(Request $request): JsonResponse
    {
        return $this->run($request, 'manage/panels/rollback', $this->handle(...));
    }

    private function handle(PanelCall $call, array &$event, array &$details): array
    {
        $actor = $call->access->context;
        if (! $call->session->superAdmin || $actor->panel !== 'admin' || $actor->account !== '1' || $call->access->panel['user_type'] !== 1 || ! $call->access->panel['modules']['management']) {
            throw new Denied('forbidden');
        }
        $data = ReleaseRequest::check($call->request, $call->endpoint);
        $panels = $call->registry->all();
        $action = basename($call->endpoint);
        $event['permission'] = 'admin.manage.panels.'.$action;
        if ($action === 'read') {
            $service = app(ReleaseCenter::class);

            return [200, 'ok', ['items' => array_map($service->inspect(...), array_values($panels)), 'otp' => $call->session->factor->enabled()]];
        }
        $target = $panels[$data['target']] ?? throw new Denied('unregistered');
        $version = $data['version'];
        $revision = $data['revision'];
        $details['target_panel'] = $target['id'];
        $details['target_name'] = $version;
        if (! RateLimiter::attempt('vma:release:'.$call->session->scope.':'.$actor->account, 5, fn () => true, 60)) {
            throw new Denied('rate_limited', 429);
        }
        $call->session->factor->reauthenticate($call->identity, $data);
        $release = new Releases($target);

        return [200, 'release_authorized', ['switch' => static fn () => $release->run($action, $version, $revision)]];
    }
}
