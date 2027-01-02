<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Panel;

use LogicException;

final readonly class PanelContext
{
    private function __construct(
        public string $id,
        public int $userType,
        public array $modules,
        public ?Context $actor = null,
        public bool $superAdmin = false,
    ) {}

    public static function fromPanel(array $panel): self
    {
        return new self($panel['id'], $panel['user_type'], $panel['modules']);
    }

    public function authenticated(Context $actor, bool $superAdmin): self
    {
        if ($this->actor !== null || $actor->panel !== $this->id || $actor->subject === '' || $actor->account === '' ||
            ($superAdmin && ($this->id !== 'admin' || $this->userType !== 1 || $actor->account !== '1'))) {
            throw new LogicException('Inconsistent panel identity');
        }

        return new self($this->id, $this->userType, $this->modules, $actor, $superAdmin);
    }

    public function can(string $permission): bool
    {
        return in_array($this->id.'.'.$permission, $this->actor->permissions ?? [], true);
    }
}
