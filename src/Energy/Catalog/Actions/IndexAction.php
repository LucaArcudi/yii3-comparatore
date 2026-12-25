<?php

declare(strict_types=1);

namespace App\Energy\Catalog\Actions;

use App\Energy\Catalog\CatalogFilter;
use App\Energy\Catalog\CatalogPolicy;
use App\Energy\Catalog\CatalogReader;
use App\Shared\Services\WebActionService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Yii\View\Renderer\WebViewRenderer;

final readonly class IndexAction
{
    private WebViewRenderer $viewRenderer;

    public function __construct(
        WebViewRenderer $viewRenderer,
        private CatalogReader $reader,
        private CatalogFilter $filter,
        private CatalogPolicy $policy,
        private WebActionService $webAction,
    ) {
        $this->viewRenderer = $viewRenderer->withViewPath('@src/Energy/Catalog/views');
    }

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->policy->canAccess()) {
            return $this->webAction->forbidden();
        }

        $filters = $this->filter->validate($request->getQueryParams());
        return $this->viewRenderer->render('index', [
            'reader' => $this->reader->getIndex($filters),
            'filters' => $filters,
            'filterRules' => $this->filter->getRules(),
            'gridUrlCreator' => $this->webAction->gridUrlCreator('energy/catalog/index', $filters),
            'currentUrl' => $this->webAction->rememberCurrent('energy.catalog.index', $request),
            'canView' => $this->policy->canView(),
        ]);
    }
}
