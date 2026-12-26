<?php

declare(strict_types=1);

namespace App\Energy\Inspection\Actions;

use App\Energy\Catalog\CatalogReader;
use App\Energy\Inspection\InspectionFilter;
use App\Energy\Inspection\InspectionPolicy;
use App\Energy\Inspection\InspectionReader;
use App\Shared\Services\WebActionService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Yii\View\Renderer\WebViewRenderer;

final readonly class IndexAction
{
    private WebViewRenderer $viewRenderer;

    public function __construct(
        WebViewRenderer $viewRenderer,
        private InspectionReader $reader,
        private InspectionFilter $filter,
        private InspectionPolicy $policy,
        private CatalogReader $catalogs,
        private WebActionService $webAction,
    ) {
        $this->viewRenderer = $viewRenderer->withViewPath('@src/Energy/Inspection/views');
    }

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->policy->canAccess()) {
            return $this->webAction->forbidden();
        }

        $editions = $this->catalogs->editionDates();
        $filters = $this->filter->forIndex($request->getQueryParams(), $editions);
        $valid = $this->filter->validPair($filters, $editions);
        $currentUrl = '/energy/inspection?' . http_build_query($filters);
        if ($valid) {
            $this->webAction->remember('energy.inspection.index', $currentUrl);
        }

        return $this->viewRenderer->render('index', [
            'editions' => $editions,
            'filters' => $filters,
            'filterRules' => $this->filter->getRules(),
            'comparison' => $valid ? $this->reader->getIndex($filters) : null,
            'gridUrlCreator' => $this->webAction->gridUrlCreator('energy/inspection/index', $filters),
            'currentUrl' => $currentUrl,
            'canView' => $this->policy->canView(),
        ]);
    }
}
