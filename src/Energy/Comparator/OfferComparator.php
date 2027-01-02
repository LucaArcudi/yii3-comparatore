<?php

declare(strict_types=1);

namespace App\Energy\Comparator;

use App\Energy\Catalog\CatalogXmlReader;
use App\Energy\Municipality\MunicipalityEntity;
use App\Energy\Offer\ConsumptionProfile;
use App\Energy\Offer\DomesticBill;
use App\Energy\Offer\OfferPresenter;
use App\Energy\Offer\OfferReader;
use App\Energy\Offer\OfferSimulation;
use App\Energy\Offer\PriceAnomaly;
use App\Energy\Tariff\TariffRates;
use App\Energy\Tariff\TariffReader;
use App\Shared\Helpers\Translate;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use SimpleXMLElement;

final readonly class OfferComparator
{
    public function __construct(private OfferReader $offers, private TariffReader $tariffs) {}

    /** Il chiamante seleziona la versione del contratto solo se identificata con certezza. */
    public function compare(
        ComparatorInput $input,
        MunicipalityEntity $town,
        string $edition,
        string $now,
        ?array $catalogContract,
        string $excludeCode = '',
    ): ComparatorResult {
        $profile = $input->profile();
        $pun = $input->simulation->toIndexPrice();
        $rates = $this->tariffs->forEdition($edition);
        $manual = in_array($input->current->contract, CurrentContractInput::MANUAL, true);
        $result = $this->reference($input, $profile, $pun, $rates, $manual ? null : $catalogContract);
        if ($manual && $catalogContract !== null && $result->reference !== null) {
            $result->catalogReference = $this->reference($input, $profile, $pun, $rates, $catalogContract)->reference;
        }
        $result->lossRate = $rates->values['lambda'] ?? null;
        $eligibility = new OfferEligibility($input, $town, $profile);
        $candidates = $this->offers->candidates($edition, $now, $input->customer, $input->priceType);
        foreach ($candidates as $row) {
            $version = (int) $row['version_id'];
            if ($version === (int) ($catalogContract['version_id'] ?? 0) || $row['code'] === $excludeCode) {
                continue;
            }
            $offer = new SimpleXMLElement((string) $row['source_xml'], LIBXML_NONET, false, CatalogXmlReader::XML_NAMESPACE);
            $excluded = $eligibility->exclusion($offer);
            if ($excluded !== null) {
                $result->excluded[$excluded] = ($result->excluded[$excluded] ?? 0) + 1;
                continue;
            }
            $terms = OfferSimulation::fromOffer($offer, $rates);
            $quote = OfferQuote::calculate($terms, $profile, $pun, $input->choices[$version] ?? []);
            $warnings = $eligibility->warnings;
            $months = (int) $offer->DettaglioOfferta?->DURATA;
            if ($months > 0 && $months < 12) {
                $warnings[] = Translate::t('Condizioni per {months} mesi. La stima le proietta su 12 mesi.', ['months' => $months]);
            }
            $result->add(new ComparedOffer(
                (int) $row['id'],
                $version,
                (string) $row['code'],
                (string) $row['name'],
                (string) $row['seller_vat'],
                (string) $row['offer_type'],
                (string) $row['valid_to'],
                OfferPresenter::activation($offer),
                OfferPresenter::payment($offer),
                $warnings,
                $quote,
                $quote->estimate === null ? null : $result->reference?->minus($quote->estimate->total),
            ));
        }
        $result->sort();

        return $result;
    }

    private function reference(
        ComparatorInput $input,
        ConsumptionProfile $profile,
        BigDecimal|BigRational|null $pun,
        TariffRates $rates,
        ?array $catalogContract,
    ): ComparatorResult {
        $current = $input->current;
        if ($input->customer === '01' && $rates->missingDomestic() !== []) {
            return new ComparatorResult(null, null, missingDomesticRates: true);
        }
        if ($catalogContract === null && $current->contract === 'none') {
            return new ComparatorResult(null, null);
        }
        if ($catalogContract === null) {
            if ($current->contract === 'pun' && $pun !== null) {
                $pun = $rates->punWithLosses($pun);
            }
            $sales = $current->manualCost($profile, $pun);
            $bill = $input->customer === '01' && $sales !== null ? DomesticBill::calculate($rates, $profile, $sales) : null;
            if ($sales !== null && ($current->unusualPrices($pun) || PriceAnomaly::annual($profile, $sales, $bill) !== null)) {
                return new ComparatorResult(null, null, checkManualPrices: true);
            }
            return new ComparatorResult($bill?->total ?? $sales, null, $bill);
        }
        $id = (int) $catalogContract['version_id'];
        $version = $this->offers->getView((int) $catalogContract['id'], $id);
        if ($version === null) {
            return new ComparatorResult(null, null);
        }

        // Il contratto può essere fuori catalogo. I parametri sono invece quelli comuni alle alternative.
        $terms = OfferSimulation::fromVersion((string) $version['source_xml'], $rates);
        $quote = OfferQuote::calculate($terms, $profile, $pun, $input->choices[$id] ?? [], current: true);
        return new ComparatorResult($quote->estimate?->total, $quote, $quote->estimate?->bill);
    }
}
