<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Logs;

use Illuminate\Database\Eloquent\Model;
use LogicException;

final class ActivityLog
{
    private Model $model;

    private array $old = [];

    private array $new = [];

    private ?string $note = null;

    private function __construct(private readonly string $key)
    {
        if (! preg_match('~^[a-z][a-z0-9_./-]{0,119}$~D', $key)) {
            throw new LogicException('Invalid activity key');
        }
    }

    public static function action(string $key): self
    {
        return new self($key);
    }

    public function subject(Model $model): self
    {
        $this->model = $model;

        return $this;
    }

    public function before(array $values): self
    {
        $this->old = $values;

        return $this;
    }

    public function after(array $values): self
    {
        $this->new = $values;

        return $this;
    }

    public function remark(string $note): self
    {
        $this->note = $note;

        return $this;
    }

    public function save(): void
    {
        $journal = ActivityJournal::current() ?? throw new LogicException('Missing authenticated activity context');
        $journal->capture($this->model, $this->old, $this->new, 'manual', $this->key, $this->note);
    }
}
