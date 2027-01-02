<?php

declare(strict_types=1);

namespace App\Energy\Comparator\Actions;

use App\Energy\Catalog\CatalogRepository;
use App\Energy\Comparator\ComparatorInput;
use App\Energy\Comparator\ComparatorPolicy;
use App\Energy\Comparator\OfferComparator;
use App\Energy\MarketPrice\MarketPricePolicy;
use App\Energy\MarketPrice\MarketPriceReader;
use App\Energy\Municipality\MunicipalityReader;
use App\Energy\Offer\OfferPolicy;
use App\Energy\Offer\OfferReader;
use App\Shared\Helpers\AppTime;
use App\Shared\Helpers\Translate;
use App\Shared\Services\WebActionService;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Validator\ValidatorInterface;
use Yiisoft\Yii\View\Renderer\WebViewRenderer;

final readonly class IndexAction
{
    private WebViewRenderer $viewRenderer;

    public function __construct(
        WebViewRenderer $viewRenderer,
        private ComparatorPolicy $policy,
        private OfferPolicy $offerPolicy,
        private MarketPricePolicy $marketPolicy,
        private MarketPriceReader $prices,
        private CatalogRepository $catalogs,
        private MunicipalityReader $towns,
        private OfferReader $offers,
        private OfferComparator $comparator,
        private ValidatorInterface $validator,
        private WebActionService $webAction,
    ) {
        $this->viewRenderer = $viewRenderer->withViewPath('@src/Energy/Comparator/views');
    }

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->policy->canAccess()) {
            return $this->webAction->forbidden();
        }
        $edition = $this->catalogs->latestDate();
        $checked = $this->towns->latestCheck();
        $now = new DateTimeImmutable('now', new DateTimeZone(AppTime::DISPLAY_ZONE));
        $input = new ComparatorInput(
            $this->validator,
            $this->marketPolicy->canAccess() ? $this->prices->punHistory() : null,
            $this->offerPolicy->canView(),
        );
        $versions = $errors = $query = [];
        $result = null;
        if ($this->webAction->isPost($request) && $edition !== null && $checked !== null) {
            $body = $request->getParsedBody();
            $data = is_array($body) ? $body : [];
            $input->fill($data);
            $lookup = isset($data['lookup']) && $input->canViewOffers && $input->current->contract === 'catalog';
            if ($input->canViewOffers && $input->current->contract === 'catalog' && mb_strlen($input->current->code) <= 64) {
                $versions = $this->offers->versionsByCode($input->current->code);
            }
            $town = $this->towns->find($input->municipalityCode());
            $errors = $input->errors($town, $versions);
            if ($lookup) {
                $input->current->version = '';
                $errors = array_intersect_key($errors, ['code' => true]);
            } elseif (($data['edition'] ?? $edition) !== $edition) {
                $errors['edition'][] = Translate::t('È disponibile un nuovo catalogo. Ripeti il confronto per aggiornare i risultati.');
            } elseif ($errors === [] && $town !== null) {
                $input->municipality = $town->label();
                $contract = $input->current->contract === 'catalog' ? $versions[(int) $input->current->version] : null;
                $result = $this->comparator->compare($input, $town, $edition, $now->format('Y-m-d H:i:s'), $contract);
                $page = $request->getQueryParams()['page'] ?? null;
                if (is_string($page) && preg_match('/^[1-9]\d{0,6}$/D', $page)) {
                    $query['page'] = $page;
                }
            }
        }

        return $this->viewRenderer->render('index', [
            'input' => $input, 'edition' => $edition, 'checked' => $checked, 'today' => $now->format('Y-m-d'),
            'errors' => $errors, 'versions' => $versions, 'result' => $result, 'query' => $query,
            'gridUrlCreator' => $this->webAction->gridUrlCreator('energy/comparator/index', []),
        ])->withHeader('Cache-Control', 'private, no-store');
    }
}
