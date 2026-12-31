<?php

declare(strict_types=1);

namespace App\Energy\ImportLog\Actions;

use App\Energy\ImportLog\ImportLogFilter;
use App\Energy\ImportLog\ImportLogPolicy;
use App\Energy\ImportLog\ImportLogReader;
use App\Shared\Services\WebActionService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Router\CurrentRoute;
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

    public function __invoke(ServerRequestInterface $request, CurrentRoute $route): ResponseInterface
    {
        if (!$this->policy->canAccess()) {
            return $this->webAction->forbidden();
        }

        $filters = $this->filter->validate($request->getQueryParams());
        $type = $route->getArgument('type');
        if ($type !== null) {
            unset($filters['import_type']);
        }
        $name = $type === null ? 'energy/import-log/index' : 'energy/import-log/type';
        $key = $type === null ? 'energy.import-log' : 'energy.import-log.' . $type;

        return $this->viewRenderer->render('index', [
            'type' => $type,
            'reader' => $this->reader->getIndex($type === null ? $filters : ['import_type' => $type, ...$filters]),
            'filters' => $filters,
            'filterRules' => $this->filter->getRules(),
            'gridUrlCreator' => $this->webAction->gridUrlCreator($name, $filters),
            'currentUrl' => $this->webAction->rememberCurrent($key . '.index', $request),
            'canView' => $this->policy->canView(),
        ]);
    }
}
