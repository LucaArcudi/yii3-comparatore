<?php

declare(strict_types=1);

use App\Energy\Catalog\Commands\ImportCommand;
use App\Shared\Commands\HelloCommand;
use App\Core\User\Commands\UserCreateCommand;

return [
    'energy:import' => ImportCommand::class,
    'hello' => HelloCommand::class,
    'user:create' => UserCreateCommand::class,
];
