<?php

declare(strict_types=1);

namespace App\Energy\Comparison\Actions;

use App\Energy\Comparison\ComparisonInput;
use App\Energy\Comparison\OfferComparator;
use HttpSoft\Response\JsonResponse;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;

final readonly class CompareAction
{
    public function __construct(private OfferComparator $comparator) {}

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        try {
            $input = ComparisonInput::fromParameters($query['kwh'] ?? null, $query['months'] ?? null);
        } catch (InvalidArgumentException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], Status::UNPROCESSABLE_ENTITY);
        }

        return new JsonResponse($this->comparator->compare($input));
    }
}
