<?php

declare(strict_types=1);

use App\Energy\Catalog\CatalogImporter;
use App\Energy\Catalog\CatalogReader;
use App\Energy\Catalog\CatalogRepository;
use App\Energy\Catalog\CatalogXmlReader;
use App\Energy\Catalog\OfferPortal;
use App\Energy\Comparator\OfferComparator;
use App\Energy\ImportLog\ImportChangeReader;
use App\Energy\ImportLog\ImportLogReader;
use App\Energy\ImportLog\ImportLogRepository;
use App\Energy\Inspection\InspectionComparator;
use App\Energy\Inspection\InspectionReader;
use App\Energy\MarketPrice\MarketPriceReader;
use App\Energy\MarketPrice\MarketPriceRepository;
use App\Energy\MarketPrice\PunCsvReader;
use App\Energy\MarketPrice\PunImporter;
use App\Energy\Municipality\IstatLocalityReader;
use App\Energy\Municipality\IstatWorkbook;
use App\Energy\Municipality\LocalityImporter;
use App\Energy\Municipality\LocalityRepository;
use App\Energy\Municipality\MunicipalityImporter;
use App\Energy\Municipality\MunicipalityReader;
use App\Energy\Municipality\MunicipalityRepository;
use App\Energy\Offer\OfferReader;
use App\Energy\Offer\OfferRepository;
use App\Energy\Offer\SimulationForm;
use App\Energy\Tariff\TariffCsvReader;
use App\Energy\Tariff\TariffImporter;
use App\Energy\Tariff\TariffReader;
use App\Energy\Tariff\TariffRepository;

return [
    CatalogImporter::class => CatalogImporter::class,
    CatalogReader::class => CatalogReader::class,
    CatalogRepository::class => CatalogRepository::class,
    CatalogXmlReader::class => CatalogXmlReader::class,
    OfferPortal::class => OfferPortal::class,
    OfferComparator::class => OfferComparator::class,
    ImportChangeReader::class => ImportChangeReader::class,
    ImportLogReader::class => ImportLogReader::class,
    ImportLogRepository::class => ImportLogRepository::class,
    InspectionComparator::class => InspectionComparator::class,
    InspectionReader::class => InspectionReader::class,
    MarketPriceReader::class => MarketPriceReader::class,
    MarketPriceRepository::class => MarketPriceRepository::class,
    PunCsvReader::class => PunCsvReader::class,
    PunImporter::class => PunImporter::class,
    IstatLocalityReader::class => IstatLocalityReader::class,
    IstatWorkbook::class => IstatWorkbook::class,
    LocalityImporter::class => LocalityImporter::class,
    LocalityRepository::class => LocalityRepository::class,
    MunicipalityImporter::class => MunicipalityImporter::class,
    MunicipalityReader::class => MunicipalityReader::class,
    MunicipalityRepository::class => MunicipalityRepository::class,
    OfferReader::class => OfferReader::class,
    OfferRepository::class => OfferRepository::class,
    SimulationForm::class => SimulationForm::class,
    TariffCsvReader::class => TariffCsvReader::class,
    TariffImporter::class => TariffImporter::class,
    TariffReader::class => TariffReader::class,
    TariffRepository::class => TariffRepository::class,
];
