<?php

declare(strict_types=1);

namespace App\Energy\Comparator;

use App\Energy\MarketPrice\PunHistory;
use App\Energy\Municipality\MunicipalityEntity;
use App\Energy\Offer\ConsumptionProfile;
use App\Energy\Offer\SimulationInput;
use App\Energy\Offer\SimulationOptions;
use App\Shared\Helpers\Translate;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\RulesProviderInterface;
use Yiisoft\Validator\ValidatorInterface;

final class ComparatorInput implements RulesProviderInterface
{
    public readonly SimulationInput $simulation;
    public readonly CurrentContractInput $current;
    public string $municipality = '';
    public string $customer = '01';
    public string $residence = '01';
    public string $operation = '01';
    public string $payment = '';
    public string $channel = '';
    public string $priceType = '';
    public string $section = 'ranked';
    public string $search = '';
    public bool $cheaper = false;
    /** @var array<int, array<string,string>> Chiavi e scelte limitate alla singola versione. */
    public array $choices = [];

    public function __construct(
        private readonly ValidatorInterface $validator,
        public readonly ?PunHistory $history,
        public readonly bool $canViewOffers,
    ) {
        $this->current = new CurrentContractInput($canViewOffers);
        $this->simulation = new SimulationInput($validator, options: new SimulationOptions(
            powerCharge: true,
            needsStartMonth: true,
            conditions: ['email', 'online', 'green'],
        ));
        $this->simulation->power = '3';
        $this->simulation->f1 = '1000';
        $this->simulation->f2 = '800';
        $this->simulation->f3 = '900';
        if ($history !== null) {
            $this->simulation->useHistory($history);
        }
    }

    public function fill(array $data): void
    {
        $this->simulation->fill($data);
        $this->current->fill($data);
        $data['section'] = $data['show'] ?? $data['section'] ?? 'ranked';
        foreach (['customer', 'residence', 'municipality', 'operation', 'payment', 'channel', 'priceType', 'section', 'search'] as $field) {
            $value = $data[$field] ?? $this->{$field};
            $this->{$field} = is_string($value) ? trim($value) : '';
        }
        $this->cheaper = ($data['cheaper'] ?? '') === '1' && $this->current->contract !== 'none';
        $choices = $data['choices'] ?? [];
        $this->choices = [];
        if (is_array($choices)) {
            foreach ($choices as $id => $items) {
                if (!is_int($id) || $id < 1 || !is_array($items)) {
                    continue;
                }
                foreach ($items as $key => $value) {
                    if (is_string($key) && is_string($value) && $value !== '' && strlen($value) <= 12
                        && (!str_starts_with($key, 'charge-') || in_array($value, ['0', '1'], true))
                        && preg_match('/^(green|custom|capacity|reintegration|customer|(?:discount|charge)-[a-f0-9]{64})$/D', $key)) {
                        $this->choices[$id][$key] = $value;
                    }
                }
            }
        }
    }

    public function municipalityCode(): string
    {
        return preg_match('/(?:^| · )(\d{6})$/D', $this->municipality, $match) ? $match[1] : '';
    }

    /** @return array<string,list<In>> */
    public function getRules(): array
    {
        $rules = [];
        foreach ([
            'customer' => ['01', '02'],
            'residence' => ['01', '02'],
            'operation' => ['01', '02', '03', '04'],
            'payment' => ['', '01', '02', '03', '04'],
            'channel' => ['', '01', '03', '04', '05'],
            'priceType' => ['', '01', '02'],
            'section' => ['ranked', 'review', 'unavailable'],
        ] as $field => $values) {
            $rules[$field] = [new In($values, strict: true, message: Translate::t('Seleziona un valore valido.'))];
        }

        return $rules;
    }

    /**
     * @param array<int,array> $versions
     * @return array<string,list<string>>
     */
    public function errors(?MunicipalityEntity $town, array $versions): array
    {
        $errors = $this->simulation->validate()->getErrorMessagesIndexedByProperty()
            + $this->validator->validate($this, $this->getRules())->getErrorMessagesIndexedByProperty()
            + $this->validator->validate($this->current, $this->current->getRules())->getErrorMessagesIndexedByProperty();
        if ($town === null || !in_array($this->municipality, [$town->label(), $town->code], true)) {
            $errors['municipality'][] = Translate::t('Scegli un comune dall’elenco o inserisci il codice ISTAT a sei cifre.');
        }
        if ($this->simulation->indexMode === 'manual' && $this->simulation->indexPrice === '') {
            $errors['indexPrice'] = [Translate::t('Inserisci il valore dell’indice per stimare la spesa.')];
        }
        if ($this->current->contract === 'catalog' && $this->canViewOffers) {
            $version = preg_match('/^[1-9]\d{0,9}$/D', $this->current->version) ? ($versions[(int) $this->current->version] ?? null) : null;
            if ($versions === []) {
                $errors['code'][] = Translate::t('Codice assente nello storico. Verificalo oppure inserisci i prezzi del contratto.');
            } elseif ($version === null || $version['customer_type'] !== $this->customer) {
                $errors['version'][] = Translate::t('Seleziona la versione del tuo contratto per il tipo di cliente indicato.');
            }
        }
        if ($this->current->contract === 'pun' && $this->simulation->indexMode === 'difference') {
            $errors['indexMode'][] = Translate::t('Seleziona un PUN per il tuo contratto attuale.');
        }
        return $errors;
    }

    public function profile(): ConsumptionProfile
    {
        $profile = $this->simulation->toProfile();
        $conditions = $profile->conditions;
        if ($this->payment === '01') {
            $conditions[] = 'debit';
        }
        return new ConsumptionProfile(
            $profile->f1,
            $profile->f2,
            $profile->f3,
            $profile->power,
            $conditions,
            $profile->startMonth,
            resident: $this->customer === '01' ? $this->residence === '01' : null,
        );
    }
}
