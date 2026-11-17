<?php

declare(strict_types=1);

use App\Http\Controllers\LegalPageController;
use Illuminate\Support\Carbon;

/*
 * The privacy policy has a version of its own (decision 2026-11-16); the terms,
 * the data processing agreement and what a company accepts stay on VERSION.
 */

it('shows the privacy policy under its own version and date', function () {
    $this->get(route('legal.privacy'))
        ->assertOk()
        ->assertSee('Version '.LegalPageController::PRIVACY_VERSION.' · gäller från 5 december 2026')
        ->assertDontSee('för befintliga kunder');
});

it('keeps the terms, the agreement and the sub-processors on the terms version', function () {
    foreach (['legal.terms', 'legal.dpa', 'legal.subprocessors', 'legal.selfHosting'] as $route) {
        $this->get(route($route))
            ->assertOk()
            ->assertSee('Version '.LegalPageController::VERSION.' · gäller för nya kunder från 5 december 2026 och för befintliga kunder från 3 februari 2027');
    }
});

it('dates 1.9 as decided: new customers from the deploy day, existing customers 60 days later', function () {
    expect(LegalPageController::VERSION)->toBe('1.9')
        ->and(LegalPageController::EFFECTIVE_NEW)->toBe('2026-12-05')
        ->and(LegalPageController::EFFECTIVE)->toBe('2027-02-03')
        ->and(Carbon::parse(LegalPageController::EFFECTIVE_NEW)->diffInDays(Carbon::parse(LegalPageController::EFFECTIVE)))->toEqual(60)
        ->and(LegalPageController::PRIVACY_VERSION)->toBe('1.9')
        ->and(LegalPageController::PRIVACY_EFFECTIVE)->toBe(LegalPageController::EFFECTIVE_NEW);
});

it('names Stripe in the terms, the agreement, the sub-processors and the privacy policy', function () {
    $this->get(route('legal.terms'))->assertSee('bankkopplingar och Stripe');
    $this->get(route('legal.dpa'))->assertSee('Återkommande intäkter och Stripe')->assertSee('Planering');
    $this->get(route('legal.subprocessors'))->assertSee('Inte underbiträde: Stripe.');
    $this->get(route('legal.privacy'))->assertSee('kopplar sitt eget Stripe-konto');
});

it('names the lookup in the company register in the privacy policy', function () {
    $this->get(route('legal.privacy'))
        ->assertSee('ifyllnad av företagsuppgifter i formulär')
        ->assertSee('skriver företagets organisationsnummer i ett formulär');
});
