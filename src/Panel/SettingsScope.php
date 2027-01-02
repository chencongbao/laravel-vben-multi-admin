<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Panel;

final class SettingsScope
{
    public static function forPanel(string $panelId): string
    {
        // A separate domain prevents overlap with legacy [panel, app name] hashes.
        return hash('sha256', 'vma:panel-settings:v1:'.$panelId);
    }
}
