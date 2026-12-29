<?php

declare(strict_types=1);

namespace App\Energy\Inspection\Actions;

use App\Energy\Catalog\CatalogReader;
use App\Energy\Inspection\ImpactSimulation;
use App\Energy\Inspection\InspectionFilter;
use App\Energy\Inspection\InspectionPolicy;
use App\Energy\Inspection\InspectionReader;
use App\Energy\Offer\OfferPolicy;
use App\Energy\Offer\SimulationForm;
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
        private InspectionReader $reader,
        private InspectionFilter $filter,
        private InspectionPolicy $policy,
        private OfferPolicy $offers,
        private CatalogReader $catalogs,
        private SimulationForm $form,
        private WebActionService $webAction,
    ) {
        $this->viewRenderer = $viewRenderer->withViewPath('@src/Energy/Inspection/views');
    }

    public function __invoke(
        ServerRequestInterface $request,
        #[RouteArgument('id')]
        int $id,
    ): ResponseInterface {
        if (!$this->policy->canView()) {
            return $this->webAction->forbidden();
        }

        $filters = $this->filter->validate($request->getQueryParams());
        if (!$this->filter->validPair($filters, $this->catalogs->editionDates())) {
            return $this->webAction->notFound();
        }
        $row = $this->reader->getView($id, $filters['from'], $filters['to']);
        if ($row === null) {
            return $this->webAction->notFound();
        }

        /** @var ImpactSimulation|null $simulation */
        $simulation = $row['simulation'];
        $form = $this->form->prepare($request, $simulation?->index, comparison: true, options: $simulation?->options());
        $impact = $simulation?->canCalculate() && $form['profile'] !== null
            ? $simulation->calculate($form['profile'], $form['input']->toIndexPrice())
            : null;

        $dates = ['from' => $filters['from'], 'to' => $filters['to']];
        $navigation = $this->webAction->viewNavigation('energy.inspection', $id, $request, '/energy/inspection?' . http_build_query($dates));

        return $this->viewRenderer->render('view', [
            'row' => $row,
            'result' => $row['result'],
            'simulation' => $simulation,
            ...$form,
            'impact' => $impact,
            'filters' => $filters,
            'gridUrlCreator' => $this->webAction->gridUrlCreator('energy/inspection/view', $dates, ['_return' => $navigation->backUrl]),
            'currentUrl' => $navigation->currentUrl,
            'backUrl' => $navigation->backUrl,
            'canViewOffer' => $this->offers->canView(),
        ]);
    }
}
