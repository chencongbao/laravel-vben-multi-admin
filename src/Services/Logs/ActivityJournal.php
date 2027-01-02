<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Logs;

use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Context;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ActivityJournal
{
    private array $entries = [];

    public function __construct(private readonly Context $ctx, private readonly int $type, private readonly ?Context $owner = null) {}

    public static function current(): ?self
    {
        return app()->bound('request') ? request()->attributes->get(self::class) : null;
    }

    public function capture(Model $model, array $old, array $new, string $kind, ?string $action = null, ?string $note = null): void
    {
        ActivitySchema::assertOwner($model, $this->owner ?? $this->ctx, $this->type);
        $id = (string) $model->getKey();
        $key = json_encode([$model->getTable(), $id], JSON_THROW_ON_ERROR);
        $entry = ActivitySchema::snapshot($model, $old, $new, $this->owner ?? $this->ctx);
        if (! $entry['before'] && ! $entry['after'] && empty($entry['model_activity']['masked']) && ! $action) {
            return;
        }
        $previous = $this->entries[$key] ?? null;
        if ($previous && $action && isset($previous['action']) && $action !== $previous['action']) {
            $key .= ':'.$action;
            $previous = $this->entries[$key] ?? null;
        }
        $entry['target'] = $id;
        if ($action && str_contains($action, '/batch_')) {
            $entry['target_name'] = $model->username ?? $model->label ?? $model->code ?? $id;
        }
        $entry['before'] = ($previous['before'] ?? []) + $entry['before'];
        $entry['after'] = $kind === 'deleted' ? [] : $entry['after'] + ($previous['after'] ?? []);
        if (isset($previous['model_activity']['masked'])) {
            $entry['model_activity']['masked'] = array_values(array_unique(array_merge($previous['model_activity']['masked'], $entry['model_activity']['masked'] ?? [])));
        }
        $entry['model_activity'] = array_replace_recursive($previous['model_activity'] ?? [], $entry['model_activity']);
        $entry['model_activity']['kind'] = $kind === 'manual' ? ($previous['model_activity']['kind'] ?? $kind) : $kind;
        $entry['action'] = $action ?? $previous['action'] ?? null;
        $entry['note'] = ActivitySchema::note($note) ?? $previous['note'] ?? null;
        if (DB::transactionLevel() > 1) {
            DB::afterRollBack(function () use ($key, $previous) {
                if ($previous === null) {
                    unset($this->entries[$key]);
                } else {
                    $this->entries[$key] = $previous;
                }
            });
        }
        $this->entries[$key] = $entry;
    }

    public function flush(array $event, array &$details, int $start): void
    {
        if ($event['panel'] !== $this->ctx->panel || $event['subject'] !== $this->ctx->subject || $event['account'] !== $this->ctx->account) {
            throw new Denied('invalid_activity_scope');
        }
        $entries = array_values($this->entries);
        if (! $entries) {
            return;
        }
        $common = array_intersect_key($details, array_flip(['session', 'roles', 'device', 'user_type', 'super_admin', 'target_panel']));
        $primary = array_shift($entries);
        $details = $primary + $details;
        foreach ($entries as $entry) {
            $extra = $event;
            $extra['trace'] = (string) Str::uuid();
            Audit::record($extra, $entry + $common + ['parent_trace' => $event['trace']], $start, 200, 'ok');
        }
        $this->entries = [];
    }
}
