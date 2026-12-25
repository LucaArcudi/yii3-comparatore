<?php

declare(strict_types=1);

namespace App\Energy\Offer;

use App\Shared\Data\GridFilter;
use Yiisoft\Validator\Rule\AnyRule;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Length;

final readonly class OfferFilter extends GridFilter
{
    public function getRules(): array
    {
        return [
            'name' => [new Length(max: 255)],
            'code' => [new Length(max: 64)],
            'seller_vat' => [new Length(max: 16)],
            'customer_type' => [new In(array_keys(OfferPresenter::customerTypes()), strict: true)],
            'offer_type' => [new In(array_keys(OfferPresenter::offerTypes()), strict: true)],
            'valid_on' => [new Date(format: 'php:Y-m-d')],
            'edition' => [new AnyRule([new In(['all', 'removed'], strict: true), new Date(format: 'php:Y-m-d')])],
        ];
    }
}
