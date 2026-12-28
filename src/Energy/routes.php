<?php

declare(strict_types=1);

use App\Energy\Catalog\Actions as CatalogActions;
use App\Energy\ImportLog\Actions as ImportLogActions;
use App\Energy\Inspection\Actions as InspectionActions;
use App\Energy\MarketPrice\Actions as MarketPriceActions;
use App\Energy\Offer\Actions as OfferActions;
use App\Shared\Middleware\RedirectGuestToLoginMiddleware;
use Yiisoft\Http\Method;
use Yiisoft\Router\Route;

return [
    Route::get('/energy/catalog')
        ->middleware(RedirectGuestToLoginMiddleware::class)
        ->action(CatalogActions\IndexAction::class)
        ->name('energy/catalog/index'),
    Route::get('/energy/catalog/view/{id:\d+}')
        ->middleware(RedirectGuestToLoginMiddleware::class)
        ->action(CatalogActions\ViewAction::class)
        ->name('energy/catalog/view'),
    Route::get('/energy/offer')
        ->middleware(RedirectGuestToLoginMiddleware::class)
        ->action(OfferActions\IndexAction::class)
        ->name('energy/offer/index'),
    Route::methods([Method::GET, Method::POST], '/energy/offer/view/{id:\d+}')
        ->middleware(RedirectGuestToLoginMiddleware::class)
        ->action(OfferActions\ViewAction::class)
        ->name('energy/offer/view'),
    Route::get('/energy/inspection')
        ->middleware(RedirectGuestToLoginMiddleware::class)
        ->action(InspectionActions\IndexAction::class)
        ->name('energy/inspection/index'),
    Route::methods([Method::GET, Method::POST], '/energy/inspection/view/{id:\d+}')
        ->middleware(RedirectGuestToLoginMiddleware::class)
        ->action(InspectionActions\ViewAction::class)
        ->name('energy/inspection/view'),
    Route::get('/energy/market-price')
        ->middleware(RedirectGuestToLoginMiddleware::class)
        ->action(MarketPriceActions\IndexAction::class)
        ->name('energy/market-price/index'),
    Route::get('/energy/import-log')
        ->middleware(RedirectGuestToLoginMiddleware::class)
        ->action(ImportLogActions\IndexAction::class)
        ->name('energy/import-log/index'),
    Route::get('/energy/import-log/view/{id:\d+}')
        ->middleware(RedirectGuestToLoginMiddleware::class)
        ->action(ImportLogActions\ViewAction::class)
        ->name('energy/import-log/view'),
];
