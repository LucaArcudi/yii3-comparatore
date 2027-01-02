<?php

declare(strict_types=1);

namespace App\Energy\Municipality\Actions;

use App\Energy\Municipality\MunicipalityReader;
use HttpSoft\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;

/** Solo i nomi pubblici necessari alla precompilazione, uguali per ogni bolletta. */
final readonly class LocalityNamesAction
{
    public function __construct(private MunicipalityReader $towns) {}

    public function __invoke(): ResponseInterface
    {
        $names = $this->towns->localityNames();
        return new JsonResponse($names, headers: ['Cache-Control' => $names === [] ? 'no-store' : 'private, max-age=3600']);
    }
}
