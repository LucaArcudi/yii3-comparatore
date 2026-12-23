<?php

declare(strict_types=1);

namespace App\Energy\Comparison\Actions;

use App\Energy\Comparison\ComparisonInput;
use App\Energy\Comparison\OfferComparator;
use Psr\Http\Message\ResponseInterface;
use Yiisoft\Router\UrlGeneratorInterface;
use Yiisoft\Yii\View\Renderer\WebViewRenderer;

final readonly class IndexAction
{
    private WebViewRenderer $viewRenderer;

    public function __construct(
        WebViewRenderer $viewRenderer,
        private OfferComparator $comparator,
        private UrlGeneratorInterface $urls,
    ) {
        $this->viewRenderer = $viewRenderer->withViewPath('@src/Energy/Comparison/views');
    }

    public function __invoke(): ResponseInterface
    {
        // Una griglia limitata permette di usare il report scaricato anche offline.
        $series = [];
        foreach (ComparisonInput::TERMS as $months) {
            foreach (range(0, 6000, 100) as $kwh) {
                $series[$months][$kwh] = $this->comparator->compare(new ComparisonInput($kwh, $months));
            }
        }

        return $this->viewRenderer->renderPartial('index', [
            'model' => [
                'offers' => [$this->comparator->first, $this->comparator->second],
                'series' => $series,
            ],
            'apiUrl' => $this->urls->generate('energy/compare'),
            'reportUrl' => $this->urls->generate('energy/index'),
        ]);
    }
}
