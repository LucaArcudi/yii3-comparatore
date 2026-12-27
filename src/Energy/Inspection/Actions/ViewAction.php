<?php

declare(strict_types=1);

namespace App\Energy\Inspection\Actions;

use App\Energy\Catalog\CatalogReader;
use App\Energy\Inspection\ImpactSimulation;
use App\Energy\Inspection\InspectionFilter;
use App\Energy\Inspection\InspectionPolicy;
use App\Energy\Inspection\InspectionReader;
use App\Energy\Inspection\SimulationInput;
use App\Energy\Offer\OfferPolicy;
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
        private WebActionService $webAction,
    ) {
        $this->viewRenderer = $viewRenderer->withViewPath('@src/Energy/Inspection/views');
    }

    public function __invoke(
        ServerRequestInterface $request,
        #[RouteArgument('id')]
        int $id,
        SimulationInput $input,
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
        $errors = [];
        $profile = $impact = null;
        if ($simulation?->canCalculate() && $this->webAction->isPost($request)) {
            $body = $request->getParsedBody();
            $validation = $input->fill(is_array($body) ? $body : [])->validate();
            if ($validation->isValid()) {
                $profile = $input->toProfile();
                $impact = $simulation->calculate($profile);
            } else {
                $errors = $validation->getErrorMessagesIndexedByProperty();
            }
        }

        $dates = ['from' => $filters['from'], 'to' => $filters['to']];
        $navigation = $this->webAction->viewNavigation('energy.inspection', $id, $request, '/energy/inspection?' . http_build_query($dates));

        return $this->viewRenderer->render('view', [
            'row' => $row,
            'result' => $row['result'],
            'simulation' => $simulation,
            'input' => $input,
            'errors' => $errors,
            'profile' => $profile,
            'impact' => $impact,
            'filters' => $filters,
            'gridUrlCreator' => $this->webAction->gridUrlCreator('energy/inspection/view', $dates, ['_return' => $navigation->backUrl]),
            'currentUrl' => $navigation->currentUrl,
            'backUrl' => $navigation->backUrl,
            'canViewOffer' => $this->offers->canView(),
        ]);
    }
}
