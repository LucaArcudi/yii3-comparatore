<?php

declare(strict_types=1);

namespace App\Energy\Offer\Actions;

use App\Energy\Offer\OfferPolicy;
use App\Energy\Offer\OfferPresenter;
use App\Energy\Offer\OfferReader;
use App\Energy\Offer\OfferSimulation;
use App\Energy\Offer\SimulationForm;
use App\Shared\Data\InputValue;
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
        private OfferReader $reader,
        private OfferPolicy $policy,
        private SimulationForm $form,
        private WebActionService $webAction,
    ) {
        $this->viewRenderer = $viewRenderer->withViewPath('@src/Energy/Offer/views');
    }

    public function __invoke(ServerRequestInterface $request, #[RouteArgument('id')] int $id): ResponseInterface
    {
        if (!$this->policy->canView()) {
            return $this->webAction->forbidden();
        }

        $query = $request->getQueryParams();
        $version = null;
        if (isset($query['version'])) {
            $version = InputValue::intOrBoundary($query['version'], min: 1);
            if (!InputValue::inRange($version, min: 1)) {
                return $this->webAction->notFound();
            }
        }
        $row = $this->reader->getView($id, $version);
        if ($row === null) {
            return $this->webAction->notFound();
        }

        $navigation = $this->webAction->viewNavigation('energy.offer', $id, $request, '/energy/offer');
        $versionId = (int) $row['version_id'];
        $pages = [];
        foreach (['prices_page', 'history_page'] as $name) {
            $page = $query[$name] ?? null;
            if (is_string($page) && preg_match('/^[1-9]\d{0,7}$/D', $page)) {
                $pages[$name] = $page;
            }
        }
        $url = '/energy/offer/view/' . $id . '?_return=' . rawurlencode($navigation->backUrl);
        // Il POST resta sulla versione visualizzata anche se nel frattempo arriva un nuovo catalogo.
        $currentUrl = $url . '&' . http_build_query(['version' => $versionId, ...$pages]);
        $simulation = OfferSimulation::fromVersion((string) $row['source_xml']);
        $form = $this->form->prepare($request, $simulation->index, comparison: false);
        $estimate = $simulation->canCalculate() && $form['profile'] !== null
            ? $simulation->calculate($form['profile'], $form['input']->toIndexPrice())
            : null;

        return $this->viewRenderer->render('view', [
            'title' => (string) $row['name'],
            'data' => (new OfferPresenter($row))->toDetailArray(),
            'versionId' => $versionId,
            'simulation' => $simulation,
            ...$form,
            'estimate' => $estimate,
            'currentUrl' => $currentUrl,
            'prices' => $this->reader->prices($versionId),
            'history' => $this->reader->history($id),
            'pages' => $pages,
            'url' => $url,
            'backUrl' => $navigation->backUrl,
        ]);
    }
}
