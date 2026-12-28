<?php

declare(strict_types=1);

namespace App\Energy\MarketPrice\Actions;

use App\Energy\ImportLog\ImportLogPolicy;
use App\Energy\MarketPrice\MarketPriceFilter;
use App\Energy\MarketPrice\MarketPricePolicy;
use App\Energy\MarketPrice\MarketPriceReader;
use App\Shared\Services\WebActionService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Yii\View\Renderer\WebViewRenderer;

final readonly class IndexAction
{
    private WebViewRenderer $viewRenderer;

    public function __construct(
        WebViewRenderer $viewRenderer,
        private MarketPriceReader $reader,
        private MarketPriceFilter $filter,
        private MarketPricePolicy $policy,
        private ImportLogPolicy $logs,
        private WebActionService $webAction,
    ) {
        $this->viewRenderer = $viewRenderer->withViewPath('@src/Energy/MarketPrice/views');
    }

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->policy->canAccess()) {
            return $this->webAction->forbidden();
        }

        $filters = $this->filter->validate($request->getQueryParams());
        return $this->viewRenderer->render('index', [
            'reader' => $this->reader->getIndex($filters),
            'months' => $this->reader->months(),
            'filters' => $filters,
            'filterRules' => $this->filter->getRules(),
            'gridUrlCreator' => $this->webAction->gridUrlCreator('energy/market-price/index', $filters),
            'currentUrl' => $this->webAction->rememberCurrent('energy.market-price.index', $request),
            'canViewLog' => $this->logs->canView(),
        ]);
    }
}
