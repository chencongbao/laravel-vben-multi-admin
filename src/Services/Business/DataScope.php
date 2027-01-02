<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Business;

use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Context;
use Chencongbao\LaravelVbenMultiAdmin\Policies\BusinessPolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final readonly class DataScope
{
    public function __construct(private Context $actor, private BusinessPolicy $policy, private string $action, private bool $write) {}

    public function ownership(): array
    {
        $keys = ['panel_id' => $this->actor->panel, 'subject' => $this->actor->subject];
        if ($this->policy->accountOnly()) {
            $keys['account'] = $this->actor->account;
        }

        return $keys;
    }

    public function query(): Builder
    {
        $model = $this->policy->model();
        $keys = $this->ownership();
        $actor = $this->actor;
        $policy = $this->policy;

        return $model::query()->withGlobalScope('businessOwnership', static function (Builder $query) use ($keys, $actor, $policy): void {
            $query->where(static function (Builder $nested) use ($policy, $actor): void {
                $policy->restrict($nested, $actor);
            });
            foreach ($keys as $column => $value) {
                $query->where($query->qualifyColumn($column), $value);
            }
        });
    }

    public function record(string $key): Model
    {
        $query = $this->query()->whereKey($key);
        $record = ($this->write ? $query->lockForUpdate() : $query)->first();
        if (! $record) {
            throw new Denied('not_found', 404);
        }
        $this->verify($record);

        return $record;
    }

    /** @return list<Model> */
    public function batch(array $ids): array
    {
        $this->ensure(array_is_list($ids) && count($ids) >= 1 && count($ids) <= 100, 422);
        $expected = [];
        foreach ($ids as $id) {
            $this->ensure((is_string($id) || is_int($id)) && preg_match('/^[1-9][0-9]{0,18}$/D', (string) $id) && ! isset($expected[$id]), 422);
            $expected[$id] = true;
        }
        $query = $this->query();
        $key = $query->getModel()->getQualifiedKeyName();
        $query->whereIn($key, $ids)->orderBy($key);
        $models = ($this->write ? $query->lockForUpdate() : $query)->get();
        $this->ensure($models->count() === count($ids), 404);
        foreach ($models as $model) {
            $this->ensure(isset($expected[$model->getKey()]), 404);
            unset($expected[$model->getKey()]);
            $this->verify($model);
        }

        return $models->values()->all();
    }

    private function verify(Model $record): void
    {
        foreach ($this->ownership() as $column => $value) {
            if ((string) $record->getRawOriginal($column) !== $value) {
                throw new Denied('not_found', 404);
            }
        }
        if (! $this->policy->allows($this->actor, $this->action, $record)) {
            throw new Denied('policy_denied');
        }
    }

    private function ensure(bool $condition, int $status): void
    {
        if (! $condition) {
            throw new Denied($status === 422 ? 'invalid_form' : 'not_found', $status);
        }
    }
}
