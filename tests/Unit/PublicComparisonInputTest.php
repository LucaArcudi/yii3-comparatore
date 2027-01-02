<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Energy\Comparator\PublicComparisonInput;
use App\Energy\MarketPrice\PunHistory;
use App\Energy\Municipality\MunicipalityEntity;
use Codeception\Test\Unit;
use Yiisoft\Validator\Validator;

final class PublicComparisonInputTest extends Unit
{
    private const PROFILE = ['municipality' => 'Pisa (PI)', 'residence' => '01', 'power' => '3', 'annual' => '1000'];

    public function testAnnualOnlyUsesTheDomesticDistributionWithoutLosingWattHours(): void
    {
        $input = new PublicComparisonInput(new Validator(), new PunHistory([]));
        $input->fill(['annual' => '1000,005'] + self::PROFILE);
        self::assertSame([], $input->errors($this->town()));
        self::assertTrue($input->estimatedBands);
        $profile = $input->comparison->profile();
        self::assertSame('330.002', (string) $profile->f1);
        self::assertSame('310.002', (string) $profile->f2);
        self::assertSame('360.001', (string) $profile->f3);
        self::assertSame('1000.005', (string) $profile->kwh());
    }

    public function testExplicitBandsAndOnlyPublicFieldsAreUsed(): void
    {
        $input = new PublicComparisonInput(new Validator(), new PunHistory([]));
        $input->fill(self::PROFILE + [
            'f1' => '0', 'f2' => '1,25', 'f3' => '998.75', 'customer' => '02', 'operation' => '03',
            'contract' => 'mono', 'rate' => '9', 'version' => '1', 'indexMode' => 'manual', 'indexPrice' => '0',
            'conditions' => ['green'], 'choices' => [1 => ['custom' => '1']], 'currentPriceType' => '01',
        ]);
        self::assertSame([], $input->errors($this->town()));
        self::assertFalse($input->estimatedBands);
        self::assertFalse($input->comparison->canViewOffers);
        self::assertSame('0', (string) $input->comparison->profile()->f1);
        self::assertSame('1.25', (string) $input->comparison->profile()->f2);
        self::assertSame('01', $input->comparison->customer);
        self::assertSame('01', $input->comparison->operation);
        self::assertSame('', $input->comparison->priceType);
        self::assertSame('none', $input->comparison->current->contract);
        self::assertNull($input->comparison->simulation->toIndexPrice());
        self::assertSame([], $input->comparison->profile()->conditions);
        self::assertSame([], $input->comparison->choices);
    }

    public function testRejectsIncompleteInvalidAndInconsistentProfiles(): void
    {
        $input = new PublicComparisonInput(new Validator(), new PunHistory([]));
        foreach ([
            ['power' => ''], ['power' => '0'], ['residence' => ''], ['residence' => '03'], ['annual' => '0'],
            ['annual' => ''], ['annual' => '1e3'], ['f1' => '500'], ['f1' => '1', 'f2' => '2', 'f3' => '3'],
            ['f1' => ['0']], ['currentPriceType' => '11'], ['code' => str_repeat('0', 65)],
        ] as $invalid) {
            $input->fill($invalid + self::PROFILE);
            self::assertNotEmpty($input->errors($this->town()));
        }
    }

    public function testOnlyOneMatchingDomesticVersionCanSupportASaving(): void
    {
        $input = new PublicComparisonInput(new Validator(), new PunHistory([]));
        $input->fill(self::PROFILE + ['code' => '000ABC', 'currentPriceType' => '02']);
        $version = ['code' => '000ABC', 'customer_type' => '01', 'offer_type' => '02'];
        self::assertSame($version, $input->matchingContract([4 => $version]));
        self::assertNull($input->matchingContract([]));
        self::assertNull($input->matchingContract([$version, $version]));
        self::assertNull($input->matchingContract([['code' => '000abc'] + $version]));
        self::assertNull($input->matchingContract([['customer_type' => '02'] + $version]));
        self::assertNull($input->matchingContract([['offer_type' => '01'] + $version]));
    }

    public function testMatchingSkipsIncompatibleVersionsAndRecognizesIdenticalReturnsOnly(): void
    {
        $input = new PublicComparisonInput(new Validator(), new PunHistory([]));
        $input->fill(self::PROFILE + ['code' => 'TEST', 'currentPriceType' => '01']);
        $match = ['code' => 'TEST', 'customer_type' => '01', 'offer_type' => '01', 'seller_vat' => '00001', 'content_hash' => 'a'];
        self::assertSame($match, $input->matchingContract([['offer_type' => '02'] + $match, $match, $match]));
        self::assertNull($input->matchingContract([$match, ['seller_vat' => '00002'] + $match]));
        self::assertNull($input->matchingContract([$match, ['content_hash' => 'b'] + $match]));
    }

    public function testBillRatesMustBeCompleteAndConsistentWithThePriceType(): void
    {
        $input = new PublicComparisonInput(new Validator(), new PunHistory([]));
        $bill = self::PROFILE + [
            'currentPriceType' => '01', 'billMode' => 'mono', 'billRate' => '0,12',
            'billMonthly' => '10,09225', 'billDispatch' => '0.015',
        ];
        foreach ([
            ['currentPriceType' => '02'], ['billRate' => '-0.1'], ['billMode' => 'catalog'],
            ['billRate' => '1e-2'], ['billMonthly' => ''], ['billDispatch' => []],
        ] as $invalid) {
            $input->fill($invalid + $bill);
            self::assertNotEmpty($input->errors($this->town()));
        }
        $input->fill($bill);
        self::assertSame([], $input->errors($this->town()));
        self::assertTrue($input->usesBillPrices());
        $comparison = $input->comparison;
        self::assertTrue($comparison->current->manualCost($comparison->profile(), null)?->isEqualTo('256.107'));
        $input->fill(['billMode' => 'pun', 'currentPriceType' => '02'] + $bill);
        self::assertSame([], $input->errors($this->town()));
        self::assertNull($comparison->current->manualCost($comparison->profile(), null));
        $input->fill(self::PROFILE);
        self::assertFalse($input->usesBillPrices());
    }

    private function town(): MunicipalityEntity
    {
        return new MunicipalityEntity('050026', 'Pisa', '050', 'Pisa', 'PI', '09', 'Toscana');
    }
}
