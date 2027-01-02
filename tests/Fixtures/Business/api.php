<?php

use MultiAdminTests\NotePolicy;
use MultiAdminTests\NotesController;

return array_map(static fn (array $item): array => [
    'method' => $item[0], 'path' => $item[1], 'controller' => [NotesController::class, $item[2]], 'permission' => 'workspace.read', 'policy' => NotePolicy::class,
], [['GET', 'notes', 'index'], ['GET', 'notes/{record}', 'show'], ['POST', 'notes/{record}', 'update'], ['POST', 'notes/batch', 'batch']]);
