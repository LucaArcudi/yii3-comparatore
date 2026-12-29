<?php

declare(strict_types=1);

namespace App\Energy\Offer;

use App\Energy\MarketPrice\MarketPricePolicy;
use App\Energy\MarketPrice\MarketPriceReader;
use App\Energy\MarketPrice\PunHistory;
use App\Shared\Services\WebActionService;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Validator\ValidatorInterface;

/** Prepara lo stesso profilo per la scheda offerta e per il confronto fra edizioni. */
final readonly class SimulationForm
{
    public function __construct(
        private ValidatorInterface $validator,
        private MarketPricePolicy $marketPricePolicy,
        private MarketPriceReader $marketPrices,
        private WebActionService $webAction,
    ) {}

    /** @return array{input: SimulationInput, punHistory: ?PunHistory, errors: array<string, list<string>>, profile: ?ConsumptionProfile} */
    public function prepare(ServerRequestInterface $request, ?OfferIndex $index, bool $comparison, ?SimulationOptions $options): array
    {
        $input = new SimulationInput(
            $this->validator,
            requireIndexPrice: !$comparison && $index !== null,
            options: $options ?? new SimulationOptions(),
        );
        $history = null;
        if ($index?->allowsPunHistory() && $this->marketPricePolicy->canAccess()) {
            $history = $this->marketPrices->punHistory();
            $input->useHistory($history);
        }

        $profile = null;
        $errors = [];
        if ($this->webAction->isPost($request)) {
            $body = $request->getParsedBody();
            $data = is_array($body) ? $body : [];
            if (!$index?->allowsManualPrice()) {
                unset($data['indexPrice']);
            }
            $validation = $input->fill($data)->validate();
            if ($validation->isValid()) {
                $profile = $input->toProfile();
            } else {
                $errors = $validation->getErrorMessagesIndexedByProperty();
            }
        }

        return ['input' => $input, 'punHistory' => $history, 'errors' => $errors, 'profile' => $profile];
    }
}
