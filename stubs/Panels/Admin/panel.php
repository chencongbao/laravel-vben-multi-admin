<?php

return [
    'id' => 'admin', 'name' => '总后台', 'user_type' => 1,
    'path' => '/admin', 'api_prefix' => '/api/admin',
    'management' => true, 'delegable' => ['workspace.read'],
    'color' => '#3457d5',
];
