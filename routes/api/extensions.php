<?php

use Chencongbao\LaravelVbenMultiAdmin\Http\Controllers\Extensions\ActionController;

return static function (array $panel): array {
    $paths = [];
    foreach ($panel['routes'] as $entry) {
        $paths['actions/'.$entry['path']] = [$entry['method'], ActionController::class, 'execute'];
    }

    return $paths;
};
