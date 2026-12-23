<?php

declare(strict_types=1);

use App\Energy\Comparison\Actions\CompareAction;
use App\Energy\Comparison\Actions\IndexAction;
use Yiisoft\Router\Route;

// Read-only demo with fictional offers. No access to customer data.
return [
    Route::get('/dopo-il-bonus')
        ->action(IndexAction::class)
        ->name('energy/index'),
    Route::get('/api/dopo-il-bonus')
        ->action(CompareAction::class)
        ->name('energy/compare'),
];
