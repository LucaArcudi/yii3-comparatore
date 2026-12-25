<?php

declare(strict_types=1);

use App\Energy\Catalog\CatalogImporter;
use App\Energy\Catalog\CatalogRepository;
use App\Energy\Catalog\CatalogXmlReader;
use App\Energy\Catalog\OfferPortal;
use App\Energy\ImportLog\ImportLogRepository;
use App\Energy\Offer\OfferReader;
use App\Energy\Offer\OfferRepository;

return [
    CatalogImporter::class => CatalogImporter::class,
    CatalogRepository::class => CatalogRepository::class,
    CatalogXmlReader::class => CatalogXmlReader::class,
    OfferPortal::class => OfferPortal::class,
    ImportLogRepository::class => ImportLogRepository::class,
    OfferReader::class => OfferReader::class,
    OfferRepository::class => OfferRepository::class,
];
