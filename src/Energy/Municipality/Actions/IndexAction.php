<?php

declare(strict_types=1);

namespace App\Energy\Municipality\Actions;

use App\Energy\Municipality\MunicipalityFilter;
use App\Energy\Municipality\MunicipalityPolicy;
use App\Energy\Municipality\MunicipalityReader;
use App\Shared\Services\WebActionService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Yii\View\Renderer\WebViewRenderer;

final readonly class IndexAction
{
    private WebViewRenderer $viewRenderer;

    public function __construct(
        WebViewRenderer $viewRenderer,
        private MunicipalityReader $reader,
        private MunicipalityFilter $filter,
        private MunicipalityPolicy $policy,
        private WebActionService $webAction,
    ) {
        $this->viewRenderer = $viewRenderer->withViewPath('@src/Energy/Municipality/views');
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
            'gridUrlCreator' => $this->webAction->gridUrlCreator('energy/municipality/index', $filters),
        ]);
    }
}
