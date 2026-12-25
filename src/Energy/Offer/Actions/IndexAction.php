<?php

declare(strict_types=1);

namespace App\Energy\Offer\Actions;

use App\Energy\Catalog\CatalogReader;
use App\Energy\Offer\OfferFilter;
use App\Energy\Offer\OfferPolicy;
use App\Energy\Offer\OfferReader;
use App\Shared\Services\WebActionService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Yii\View\Renderer\WebViewRenderer;

final readonly class IndexAction
{
    private WebViewRenderer $viewRenderer;

    public function __construct(
        WebViewRenderer $viewRenderer,
        private OfferReader $reader,
        private OfferFilter $filter,
        private OfferPolicy $policy,
        private CatalogReader $catalogs,
        private WebActionService $webAction,
    ) {
        $this->viewRenderer = $viewRenderer->withViewPath('@src/Energy/Offer/views');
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
            'gridUrlCreator' => $this->webAction->gridUrlCreator('energy/offer/index', $filters),
            'currentUrl' => $this->webAction->rememberCurrent('energy.offer.index', $request),
            'editions' => $this->catalogs->editionDates(),
            'canView' => $this->policy->canView(),
        ]);
    }
}
