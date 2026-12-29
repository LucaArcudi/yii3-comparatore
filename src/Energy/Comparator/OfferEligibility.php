<?php

declare(strict_types=1);

namespace App\Energy\Comparator;

use App\Energy\Municipality\MunicipalityEntity;
use App\Energy\Offer\ConsumptionProfile;
use App\Energy\Offer\OfferLimits;
use App\Energy\Offer\OfferPresenter;
use App\Shared\Helpers\Translate;
use SimpleXMLElement;

/** Requisiti di sottoscrizione SII §7.1. Ogni esclusione conta una sola volta. */
final class OfferEligibility
{
    /** @var list<string> */
    public array $warnings = [];

    public function __construct(
        private readonly ComparatorInput $input,
        private readonly MunicipalityEntity $town,
        private readonly ConsumptionProfile $profile,
    ) {}

    public function exclusion(SimpleXMLElement $offer): ?string
    {
        $this->warnings = [];
        $detail = $offer->DettaglioOfferta;
        if (trim((string) $detail?->OFFERTA_SINGOLA) !== 'SI') {
            return Translate::t('Fornitura singola non confermata');
        }
        $residence = trim((string) $detail?->DOMESTICO_RESIDENTE);
        if ($this->input->customer === '01' && !in_array($residence, ['', '03', $this->input->residence], true)) {
            return Translate::t('Residenza');
        }
        $operations = [];
        foreach ($detail?->TIPOLOGIA_ATT_CONTR ?? [] as $code) {
            $operations[] = trim((string) $code);
        }
        if (!in_array('99', $operations, true) && !in_array($this->input->operation, $operations, true)) {
            return Translate::t('Operazione contrattuale');
        }
        if (!$this->inArea($offer)) {
            return Translate::t('Zona di fornitura');
        }
        if (OfferLimits::fromOffer($offer)->violations($this->profile) !== []) {
            return Translate::t('Limiti di potenza o consumo');
        }

        $channels = [];
        /** @var SimpleXMLElement $group */
        foreach ($detail?->ModalitaAttivazione ?? [] as $group) {
            foreach ($group->MODALITA ?? [] as $channel) {
                $channels[] = trim((string) $channel);
            }
        }
        if ($this->input->channel !== '' && !in_array('02', $channels, true) && !in_array($this->input->channel, $channels, true)) {
            if (!in_array('99', $channels, true)) {
                return Translate::t('Canale di attivazione');
            }
            $this->warnings[] = Translate::t('Canale da verificare') . ' · ' . OfferPresenter::activation($offer);
        }
        $methods = [];
        /** @var SimpleXMLElement $payment */
        foreach ($offer->MetodoPagamento ?? [] as $payment) {
            $methods[] = trim((string) $payment->MODALITA_PAGAMENTO);
        }
        if ($this->input->payment !== '' && !in_array($this->input->payment, $methods, true)) {
            if (!in_array('99', $methods, true)) {
                return Translate::t('Metodo di pagamento');
            }
            $this->warnings[] = Translate::t('Pagamento da verificare') . ' · ' . OfferPresenter::payment($offer);
        }
        /** @var SimpleXMLElement $condition */
        foreach ($offer->CondizioniContrattuali ?? [] as $condition) {
            if (trim((string) $condition->LIMITANTE) === '01') {
                $this->warnings[] = trim((string) $condition->DESCRIZIONE) ?: Translate::t('Condizione limitante senza descrizione.');
            }
        }
        return null;
    }

    private function inArea(SimpleXMLElement $offer): bool
    {
        if (!isset($offer->ZoneOfferta)) {
            return true;
        }
        $codes = ['REGIONE' => $this->town->regionCode, 'PROVINCIA' => $this->town->provinceCode, 'COMUNE' => $this->town->code];
        /** @var SimpleXMLElement $zone */
        foreach ($offer->ZoneOfferta as $zone) {
            foreach ($codes as $field => $expected) {
                foreach ($zone->{$field} ?? [] as $code) {
                    if (trim((string) $code) === $expected) {
                        return true;
                    }
                }
            }
        }
        return false;
    }
}
