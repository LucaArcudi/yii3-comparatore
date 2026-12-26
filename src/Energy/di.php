<?php

declare(strict_types=1);

use App\Energy\Catalog\CatalogImporter;
use App\Energy\Catalog\CatalogReader;
use App\Energy\Catalog\CatalogRepository;
use App\Energy\Catalog\CatalogXmlReader;
use App\Energy\Catalog\OfferPortal;
use App\Energy\ImportLog\ImportLogReader;
use App\Energy\ImportLog\ImportLogRepository;
use App\Energy\Inspection\InspectionComparator;
use App\Energy\Inspection\InspectionReader;
use App\Energy\Offer\OfferReader;
use App\Energy\Offer\OfferRepository;

return [
    CatalogImporter::class => CatalogImporter::class,
    CatalogReader::class => CatalogReader::class,
    CatalogRepository::class => CatalogRepository::class,
    CatalogXmlReader::class => CatalogXmlReader::class,
    OfferPortal::class => OfferPortal::class,
    ImportLogReader::class => ImportLogReader::class,
    ImportLogRepository::class => ImportLogRepository::class,
    InspectionComparator::class => InspectionComparator::class,
    InspectionReader::class => InspectionReader::class,
    OfferReader::class => OfferReader::class,
    OfferRepository::class => OfferRepository::class,
];
