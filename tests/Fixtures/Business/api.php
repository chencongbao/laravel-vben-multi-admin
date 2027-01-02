<?php

use MultiAdminTests\NotePolicy;
use MultiAdminTests\NotesController;

return array_map(static fn (array $item): array => [
    ...($item[2] === 'batch' ? ['rules' => ['ids' => 'required|array|list|max:50', 'ids.*' => 'integer:strict|min:1|distinct:strict']] : []),
    'method' => $item[0], 'path' => $item[1], 'controller' => [NotesController::class, $item[2]], 'permission' => 'workspace.read', 'policy' => NotePolicy::class,
], [['GET', 'notes', 'index'], ['GET', 'notes/{record}', 'show'], ['POST', 'notes/{record}', 'update'], ['POST', 'notes/batch', 'batch']]);
