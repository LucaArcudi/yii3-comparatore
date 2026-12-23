<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Energy\Comparison\ComparisonInput;
use App\Energy\Comparison\Offer;
use App\Energy\Comparison\OfferComparator;
use Codeception\Attribute\DataProvider;
use Codeception\Test\Unit;
use InvalidArgumentException;

final class EnergyComparisonTest extends Unit
{
    private function comparator(): OfferComparator
    {
        $definitions = require dirname(__DIR__, 2) . '/src/Energy/di.php';
        return $definitions[OfferComparator::class]();
    }

    public function testCreditIsAppliedOnceAcrossTwoYears(): void
    {
        $offers = $this->comparator();
        $year = $offers->compare(new ComparisonInput(2700, 12));
        $both = $offers->compare(new ComparisonInput(2700, 24));

        self::assertSame(41850, $year->left->energyCents);
        self::assertSame(10800, $year->left->fixedCents);
        self::assertSame(6000, $year->left->discountCents);
        self::assertSame(6000, $both->left->discountCents);
        self::assertSame([46650, 47400], [$year->left->totalCents, $year->right->totalCents]);
        self::assertSame([99300, 94800], [$both->left->totalCents, $both->right->totalCents]);
        self::assertSame(['Luce Start', 750], [$year->cheaper, $year->differenceCents]);
        self::assertSame(['Luce Base', 4500], [$both->cheaper, $both->differenceCents]);
    }

    public function testTieAndAdjacentConsumptionValues(): void
    {
        $offers = $this->comparator();
        foreach ([12 => 3200, 24 => 1200] as $term => $kwh) {
            $tie = $offers->compare(new ComparisonInput($kwh, $term));
            self::assertNull($tie->cheaper);
            self::assertSame(0, $tie->differenceCents);
            self::assertSame('Luce Start', $offers->compare(new ComparisonInput($kwh - 1, $term))->cheaper);
            self::assertSame('Luce Base', $offers->compare(new ComparisonInput($kwh + 1, $term))->cheaper);
        }
    }

    public function testOrderDoesNotChangeTheOutcome(): void
    {
        $offers = $this->comparator();
        $flipped = new OfferComparator($offers->second, $offers->first);
        $input = new ComparisonInput(2700, 12);
        self::assertSame($offers->compare($input)->cheaper, $flipped->compare($input)->cheaper);
        self::assertSame($offers->compare($input)->differenceCents, $flipped->compare($input)->differenceCents);
    }

    public function testAnnualRoundingAndLimits(): void
    {
        $offers = $this->comparator();
        self::assertSame(4800, $offers->compare(ComparisonInput::fromParameters('0', '12'))->left->totalCents);
        self::assertSame(32, $offers->compare(new ComparisonInput(1, 24))->left->energyCents);
        self::assertSame(15, (new Offer('Test', 154, 0))->quote(new ComparisonInput(1, 12))->energyCents);
        self::assertSame(50000, ComparisonInput::fromParameters('50000', '24')->annualKwh);
    }

    public static function invalidInput(): array
    {
        return [
            [null, '12'], ['0', ''], ['0', 18], ['-1', '12'], ['1.5', '12'],
            ['50001', '24'], ['1e3', '24'], ['0003', '12'], [['2700'], '12'],
            ['12', ['12']], [false, '24'], [3.4, '24'], [str_repeat('9', 90), '12'],
        ];
    }

    #[DataProvider('invalidInput')]
    public function testRejectsBadInput(mixed $kwh, mixed $months): void
    {
        $this->expectException(InvalidArgumentException::class);
        ComparisonInput::fromParameters($kwh, $months);
    }

    public function testDiscountCannotExceedFirstYearFee(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Offer('Test', 155, 100, 1201);
    }

    public function testEnergyPriceCannotBeNegative(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Offer('Test', -1, 100);
    }

    public function testRejectsDuplicateNames(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new OfferComparator(new Offer('A', 150, 100), new Offer('A', 130, 300));
    }
}
