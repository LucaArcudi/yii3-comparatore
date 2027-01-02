<?php

declare(strict_types=1);

use App\Energy\Catalog\Commands\ImportCommand;
use App\Energy\Catalog\Commands\ImportHistoryCommand;
use App\Energy\MarketPrice\Commands\ImportPunCommand;
use App\Energy\Municipality\Commands\ImportLocalitiesCommand;
use App\Energy\Municipality\Commands\ImportMunicipalitiesCommand;
use App\Energy\Tariff\Commands\ImportTariffsCommand;
use App\Shared\Commands\HelloCommand;
use App\Core\User\Commands\UserCreateCommand;

return [
    'energy:import' => ImportCommand::class,
    'energy:import-history' => ImportHistoryCommand::class,
    'energy:import-localities' => ImportLocalitiesCommand::class,
    'energy:import-municipalities' => ImportMunicipalitiesCommand::class,
    'energy:import-pun' => ImportPunCommand::class,
    'energy:import-tariffs' => ImportTariffsCommand::class,
    'hello' => HelloCommand::class,
    'user:create' => UserCreateCommand::class,
];
