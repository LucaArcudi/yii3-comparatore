<?php

declare(strict_types=1);

namespace App\Energy\ImportLog\Actions;

use App\Energy\Catalog\CatalogPolicy;
use App\Energy\ImportLog\ImportChangeFilter;
use App\Energy\ImportLog\ImportChangeReader;
use App\Energy\ImportLog\ImportLogEntity;
use App\Energy\ImportLog\ImportLogPolicy;
use App\Energy\ImportLog\ImportLogPresenter;
use App\Energy\ImportLog\ImportLogReader;
use App\Energy\MarketPrice\MarketPricePolicy;
use App\Energy\Municipality\MunicipalityPolicy;
use App\Energy\Offer\OfferPolicy;
use App\Energy\Tariff\TariffPolicy;
use App\Shared\Services\WebActionService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Router\CurrentRoute;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Yii\View\Renderer\WebViewRenderer;

final readonly class ViewAction
{
    private WebViewRenderer $viewRenderer;

    public function __construct(
        WebViewRenderer $viewRenderer,
        private ImportLogReader $reader,
        private ImportChangeReader $changes,
        private ImportChangeFilter $filter,
        private ImportLogPolicy $policy,
        private CatalogPolicy $catalogs,
        private OfferPolicy $offers,
        private MarketPricePolicy $prices,
        private TariffPolicy $tariffs,
        private MunicipalityPolicy $municipalities,
        private WebActionService $webAction,
    ) {
        $this->viewRenderer = $viewRenderer->withViewPath('@src/Energy/ImportLog/views');
    }

    public function __invoke(ServerRequestInterface $request, CurrentRoute $route, #[RouteArgument('id')] int $id): ResponseInterface
    {
        if (!$this->policy->canView()) {
            return $this->webAction->forbidden();
        }
        $row = $this->reader->getView($id);
        $type = $route->getArgument('type');
        if ($row === null || ($type !== null && $row['import_type'] !== $type)) {
            return $this->webAction->notFound();
        }

        $baseUrl = '/energy/import-log' . ($type === null ? '' : '/' . $type);
        $key = $type === null ? 'energy.import-log' : 'energy.import-log.' . $type;
        $navigation = $this->webAction->viewNavigation($key, $id, $request, $baseUrl);
        $changeCount = (int) $row['new_count'] + (int) $row['changed_count'] + (int) $row['removed_count'] + (int) $row['returned_count'];
        $hasChanges = $row['status'] === ImportLogEntity::IMPORTED && $changeCount > 0;
        $showChanges = $hasChanges && match ($row['import_type']) {
            ImportLogEntity::CATALOG => $this->offers->canAccess(),
            ImportLogEntity::PUN => $this->prices->canAccess(),
            ImportLogEntity::TARIFF => $this->tariffs->canAccess(),
            ImportLogEntity::ISTAT, ImportLogEntity::LOCALITY => $this->municipalities->canAccess(),
            default => false,
        };
        $recoveredCount = $showChanges ? $this->changes->recoveredCount($row) : null;
        $filters = $this->filter->validate($request->getQueryParams());
        $operations = $recoveredCount === null ? ImportLogPresenter::operations((string) $row['import_type']) : [];
        if (!isset($operations[$filters['operation'] ?? ''])) {
            unset($filters['operation']);
        }

        return $this->viewRenderer->render('view', [
            'data' => (new ImportLogPresenter($row))->toDetailArray(),
            'type' => $type,
            'baseUrl' => $baseUrl,
            'hasChanges' => $hasChanges,
            'changes' => $showChanges ? $this->changes->getIndex($row, $filters) : null,
            'changeCount' => $changeCount,
            'recoveredCount' => $recoveredCount,
            'operations' => $operations,
            'canViewOffer' => $row['import_type'] === ImportLogEntity::CATALOG && $this->offers->canView(),
            'filters' => $filters,
            'filterRules' => $this->filter->getRules(),
            'gridUrlCreator' => $this->webAction->gridUrlCreator(
                $type === null ? 'energy/import-log/view' : 'energy/import-log/report',
                $filters,
                ['_return' => $navigation->backUrl],
            ),
            'catalogId' => $this->catalogs->canView() ? $row['catalog_id'] : null,
            'backUrl' => $navigation->backUrl,
            'currentUrl' => $navigation->currentUrl,
        ]);
    }
}
