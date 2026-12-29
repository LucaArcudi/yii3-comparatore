<?php

declare(strict_types=1);

namespace App\Energy\Comparator\Actions;

use App\Energy\Comparator\ComparatorPolicy;
use App\Energy\Municipality\MunicipalityReader;
use App\Shared\Services\WebActionService;
use HttpSoft\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final readonly class MunicipalitiesAction
{
    public function __construct(
        private ComparatorPolicy $policy,
        private MunicipalityReader $towns,
        private WebActionService $webAction,
    ) {}

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->policy->canAccess()) {
            return $this->webAction->forbidden();
        }

        $prefix = $request->getQueryParams()['q'] ?? '';
        $prefix = is_string($prefix) ? trim($prefix) : '';
        return new JsonResponse(mb_strlen($prefix) >= 2 && mb_strlen($prefix) <= 150 ? $this->towns->suggestions($prefix) : []);
    }
}
