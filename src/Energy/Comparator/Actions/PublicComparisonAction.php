<?php

declare(strict_types=1);

namespace App\Energy\Comparator\Actions;

use App\Energy\Catalog\CatalogRepository;
use App\Energy\Comparator\OfferComparator;
use App\Energy\Comparator\PublicComparisonInput;
use App\Energy\MarketPrice\MarketPriceReader;
use App\Energy\Municipality\MunicipalityReader;
use App\Energy\Offer\OfferReader;
use App\Shared\Helpers\AppTime;
use App\Shared\Helpers\Translate;
use App\Shared\Services\WebActionService;
use DateTimeImmutable;
use DateTimeZone;
use HttpSoft\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Validator\ValidatorInterface;
use Yiisoft\Yii\View\Renderer\WebViewRenderer;

final readonly class PublicComparisonAction
{
    private const HEADERS = ['Cache-Control' => 'private, no-store'];
    private WebViewRenderer $viewRenderer;

    public function __construct(
        WebViewRenderer $viewRenderer,
        private CatalogRepository $catalogs,
        private MunicipalityReader $towns,
        private MarketPriceReader $prices,
        private OfferReader $offers,
        private OfferComparator $comparator,
        private ValidatorInterface $validator,
        private WebActionService $webAction,
    ) {
        $this->viewRenderer = $viewRenderer->withViewPath('@src/Energy/Comparator/views');
    }

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        $edition = $this->catalogs->latestDate();
        if ($edition === null || $this->towns->latestCheck() === null) {
            return new JsonResponse(['warning' => Translate::t('Il catalogo o i dati dei comuni non sono ancora disponibili. Riprova più tardi.')], 503, self::HEADERS);
        }
        $input = new PublicComparisonInput($this->validator, $this->prices->punHistory());
        $body = $request->getParsedBody();
        $input->fill(is_array($body) ? $body : []);
        $town = $this->towns->resolve($input->municipality);
        $errors = $input->errors($town);
        if ($errors !== [] || $town === null) {
            return new JsonResponse(['errors' => $errors], 422, self::HEADERS);
        }

        $versions = $input->code === '' ? [] : $this->offers->versionsByCode($input->code);
        $contract = $input->matchingContract($versions);
        $now = new DateTimeImmutable('now', new DateTimeZone(AppTime::DISPLAY_ZONE));
        $result = $this->comparator->compare(
            $input->comparison,
            $town,
            $edition,
            $now->format('Y-m-d H:i:s'),
            $contract,
            $input->code,
        );
        if ($result->missingDomesticRates) {
            return new JsonResponse(['warning' => Translate::t('Mancano alcune tariffe per stimare la bolletta completa. Riprova dopo il prossimo aggiornamento.')], 503, self::HEADERS);
        }

        $page = $request->getQueryParams()['page'] ?? null;
        $html = $this->viewRenderer->renderPartialAsString('public-results', [
            'input' => $input, 'result' => $result, 'edition' => $edition,
            'place' => $town->name . ' (' . $town->provinceAbbr . ')',
            'found' => $versions !== [], 'matched' => $contract !== null,
            'query' => is_string($page) && preg_match('/^[1-9]\d{0,6}$/D', $page) ? ['page' => $page] : [],
            'gridUrlCreator' => $this->webAction->gridUrlCreator('energy/comparator/public', []),
        ]);
        return new JsonResponse(['html' => $html], headers: self::HEADERS);
    }
}
