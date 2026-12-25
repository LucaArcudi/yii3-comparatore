<?php

declare(strict_types=1);

namespace App\Energy\Catalog\Actions;

use App\Energy\ImportLog\ImportLogPolicy;
use App\Energy\Offer\OfferPolicy;
use App\Energy\Catalog\CatalogPolicy;
use App\Energy\Catalog\CatalogPresenter;
use App\Energy\Catalog\CatalogReader;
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
        private CatalogReader $reader,
        private CatalogPolicy $policy,
        private OfferPolicy $offers,
        private ImportLogPolicy $logs,
        private WebActionService $webAction,
    ) {
        $this->viewRenderer = $viewRenderer->withViewPath('@src/Energy/Catalog/views');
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

        $navigation = $this->webAction->viewNavigation('energy.catalog', $id, $request, '/energy/catalog');
        return $this->viewRenderer->render('view', [
            'data' => (new CatalogPresenter($row))->toDetailArray(),
            'edition' => $this->offers->canAccess() ? $row['edition_date'] : null,
            'logId' => $this->logs->canView() ? $row['log_id'] : null,
            'backUrl' => $navigation->backUrl,
            'currentUrl' => $navigation->currentUrl,
        ]);
    }
}
