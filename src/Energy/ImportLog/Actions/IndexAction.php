<?php

declare(strict_types=1);

namespace App\Energy\ImportLog\Actions;

use App\Energy\ImportLog\ImportLogFilter;
use App\Energy\ImportLog\ImportLogPolicy;
use App\Energy\ImportLog\ImportLogReader;
use App\Shared\Services\WebActionService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Yii\View\Renderer\WebViewRenderer;

final readonly class IndexAction
{
    private WebViewRenderer $viewRenderer;

    public function __construct(
        WebViewRenderer $viewRenderer,
        private ImportLogReader $reader,
        private ImportLogFilter $filter,
        private ImportLogPolicy $policy,
        private WebActionService $webAction,
    ) {
        $this->viewRenderer = $viewRenderer->withViewPath('@src/Energy/ImportLog/views');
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
            'gridUrlCreator' => $this->webAction->gridUrlCreator('energy/import-log/index', $filters),
            'currentUrl' => $this->webAction->rememberCurrent('energy.import-log.index', $request),
            'canView' => $this->policy->canView(),
        ]);
    }
}
