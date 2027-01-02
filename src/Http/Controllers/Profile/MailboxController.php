<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Profile;

use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\PanelController;
use Chencongbao\LaravelVbenMultiAdmin\Http\PanelCall;
use Chencongbao\LaravelVbenMultiAdmin\Services\Management\Catalog;
use Chencongbao\LaravelVbenMultiAdmin\Services\Profile\MailCenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class MailboxController extends PanelController
{
    public function show(Request $request): JsonResponse
    {
        return $this->run($request, 'manage/mailbox/read', $this->handle(...));
    }

    public function send(Request $request): JsonResponse
    {
        return $this->run($request, 'manage/mailbox/send', $this->handle(...));
    }

    public function verify(Request $request): JsonResponse
    {
        return $this->run($request, 'manage/mailbox/verify', $this->handle(...));
    }

    private function handle(PanelCall $call, array &$event, array &$details): array
    {
        $request = $call->request;
        $endpoint = $call->endpoint;
        $session = $call->session;
        $context = $call->access->context;
        $factor = $call->session->factor;
        $managed = $call->access->panel['management'] ?? false;
        if (! $managed && $request->isMethod('post')) {
            Catalog::lock($session->scope);
        }

        return [200, 'ok', MailCenter::handle($request, $context, $call->identity, $factor, $endpoint, $event, $details)];
    }
}
