<?php

declare(strict_types=1);

namespace App\Tests\Web;

use App\Tests\Support\WebTester;

final class HomePageCest
{
    public function reviewStartsHiddenWithNoSampleValues(WebTester $I): void
    {
        $I->amOnPage('/');
        $I->seeElement('#bill-pdf[type=file]');
        $I->dontSeeElement('form input[type=file]');
        $I->seeElement('.app-public-steps + #bill-review[hidden] form');
        $I->seeElement('#bill-review input[type=text][name=code]');
        foreach (['municipality', 'power', 'annual', 'f1', 'f2', 'f3', 'offerName', 'code'] as $name) {
            $I->seeInField($name, '');
        }
    }

    public function openLogin(WebTester $I): void
    {
        $I->amOnPage('/');
        $I->see('Quanto puoi risparmiare', 'h1');
        $I->click('Accedi');
        $I->seeInCurrentUrl('/login');
        $I->seeElement('form[action="/login"]');
    }

    public function openRegistration(WebTester $I): void
    {
        $I->amOnPage('/');
        $I->click('Registrati');
        $I->seeInCurrentUrl('/register');
        $I->seeElement('form[action="/register"]');
    }
}
