<?php

declare(strict_types=1);

use App\Energy\Comparison\Commands\CompareCommand;
use App\Shared\Commands\HelloCommand;
use App\Core\User\Commands\UserCreateCommand;

return [
    'energy:compare' => CompareCommand::class,
    'hello' => HelloCommand::class,
    'user:create' => UserCreateCommand::class,
];
