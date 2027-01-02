<?php

declare(strict_types=1);

use App\Energy\Catalog\Actions as CatalogActions;
use App\Energy\Comparator\Actions as ComparatorActions;
use App\Energy\ImportLog\Actions as ImportLogActions;
use App\Energy\Inspection\Actions as InspectionActions;
use App\Energy\MarketPrice\Actions as MarketPriceActions;
use App\Energy\Municipality\Actions as MunicipalityActions;
use App\Energy\Offer\Actions as OfferActions;
use App\Energy\Tariff\Actions as TariffActions;
use App\Shared\Middleware\RedirectGuestToLoginMiddleware;
use Yiisoft\Http\Method;
use Yiisoft\Router\Route;

return [
    Route::get('/localita-fornitura')
        ->action(MunicipalityActions\LocalityNamesAction::class)
        ->name('energy/municipality/public-localities'),
    Route::post('/confronta-offerte')
        ->action(ComparatorActions\PublicComparisonAction::class)
        ->name('energy/comparator/public'),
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
    Route::methods([Method::GET, Method::POST], '/energy/comparator')
        ->middleware(RedirectGuestToLoginMiddleware::class)
        ->action(ComparatorActions\IndexAction::class)
        ->name('energy/comparator/index'),
    Route::get('/energy/comparator/municipalities')
        ->middleware(RedirectGuestToLoginMiddleware::class)
        ->action(ComparatorActions\MunicipalitiesAction::class)
        ->name('energy/comparator/municipalities'),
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
    Route::get('/energy/tariff')
        ->middleware(RedirectGuestToLoginMiddleware::class)
        ->action(TariffActions\IndexAction::class)
        ->name('energy/tariff/index'),
    Route::get('/energy/municipality')
        ->middleware(RedirectGuestToLoginMiddleware::class)
        ->action(MunicipalityActions\IndexAction::class)
        ->name('energy/municipality/index'),
    Route::get('/energy/import-log/{type:catalog|pun|tariff|istat|locality}')
        ->middleware(RedirectGuestToLoginMiddleware::class)
        ->action(ImportLogActions\IndexAction::class)
        ->name('energy/import-log/type'),
    Route::get('/energy/import-log/{type:catalog|pun|tariff|istat|locality}/view/{id:\d+}')
        ->middleware(RedirectGuestToLoginMiddleware::class)
        ->action(ImportLogActions\ViewAction::class)
        ->name('energy/import-log/report'),
    Route::get('/energy/import-log')
        ->middleware(RedirectGuestToLoginMiddleware::class)
        ->action(ImportLogActions\IndexAction::class)
        ->name('energy/import-log/index'),
    Route::get('/energy/import-log/view/{id:\d+}')
        ->middleware(RedirectGuestToLoginMiddleware::class)
        ->action(ImportLogActions\ViewAction::class)
        ->name('energy/import-log/view'),
];
