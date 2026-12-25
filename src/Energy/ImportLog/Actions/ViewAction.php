<?php

declare(strict_types=1);

namespace App\Energy\ImportLog\Actions;

use App\Energy\Catalog\CatalogPolicy;
use App\Energy\ImportLog\ImportLogPolicy;
use App\Energy\ImportLog\ImportLogPresenter;
use App\Energy\ImportLog\ImportLogReader;
use App\Shared\Services\WebActionService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Yii\View\Renderer\WebViewRenderer;

final readonly class ViewAction
{
    private WebViewRenderer $viewRenderer;

    public function __construct(
        WebViewRenderer $viewRenderer,
        private ImportLogReader $reader,
        private ImportLogPolicy $policy,
        private CatalogPolicy $catalogs,
        private WebActionService $webAction,
    ) {
        $this->viewRenderer = $viewRenderer->withViewPath('@src/Energy/ImportLog/views');
    }

    public function __invoke(ServerRequestInterface $request, #[RouteArgument('id')] int $id): ResponseInterface
    {
        if (!$this->policy->canView()) {
            return $this->webAction->forbidden();
        }
        $row = $this->reader->getView($id);
        if ($row === null) {
            return $this->webAction->notFound();
        }

        $navigation = $this->webAction->viewNavigation('energy.import-log', $id, $request, '/energy/import-log');
        return $this->viewRenderer->render('view', [
            'data' => (new ImportLogPresenter($row))->toDetailArray(),
            'catalogId' => $this->catalogs->canView() ? $row['catalog_id'] : null,
            'backUrl' => $navigation->backUrl,
            'currentUrl' => $navigation->currentUrl,
        ]);
    }
}
