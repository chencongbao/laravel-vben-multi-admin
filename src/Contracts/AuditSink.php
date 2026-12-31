<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Contracts;

// Use an independent append-only destination. Throw on failure.
// Prepared operations must be reconciled by trace against committed vma_events.
interface AuditSink
{
    public function append(array $record): void;
}
