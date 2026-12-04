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

it('dates the terms and the agreement for new and existing customers', function () {
    foreach (['legal.terms', 'legal.dpa'] as $route) {
        $this->get(route($route))
            ->assertOk()
            ->assertSee('Version '.LegalPageController::VERSION.' · gäller för nya kunder från 5 december 2026 och för befintliga kunder från 3 februari 2027');
    }
});

it('dates the sub-processor and self-hosting pages from the day they are published', function () {
    foreach (['legal.subprocessors', 'legal.selfHosting'] as $route) {
        $this->get(route($route))
            ->assertOk()
            ->assertSee('Version '.LegalPageController::VERSION.' · gäller från 5 december 2026')
            ->assertDontSee('för befintliga kunder');
    }
});

/*
 * Real time on purpose, no travelTo: this test is the brake on merging too
 * early. Version 1.9 says it applies to new customers from EFFECTIVE_NEW, so
 * the branch must not reach main (which deploys) before that day. Until
 * 2026-12-05 in Stockholm this test is red, and that is intended.
 */
it('is not published before the day it says it applies from', function () {
    $today = Carbon::now('Europe/Stockholm')->toDateString();

    expect($today >= LegalPageController::EFFECTIVE_NEW)->toBeTrue('EFFECTIVE_NEW '.LegalPageController::EFFECTIVE_NEW.' is after today '.$today.': do not merge 1.9 yet')
        ->and($today >= LegalPageController::PRIVACY_EFFECTIVE)->toBeTrue('PRIVACY_EFFECTIVE '.LegalPageController::PRIVACY_EFFECTIVE.' is after today '.$today.': do not merge 1.9 yet');
});

it('keeps the earlier versions readable, frozen and linked from the current pages', function () {
    foreach (['legal.termsVersion', 'legal.dpaVersion', 'legal.subprocessorsVersion'] as $route) {
        foreach (['1-7', '1-8'] as $version) {
            $this->get(route($route, ['version' => $version]))
                ->assertOk()
                ->assertSee('Version '.str_replace('-', '.', $version).' · gäller från 2027-01-18')
                ->assertSee('Arkiverad version.');

            $document = ['legal.termsVersion' => 'terms', 'legal.dpaVersion' => 'dpa', 'legal.subprocessorsVersion' => 'subprocessors'][$route];
            $html = LegalPageController::archivedHtml($document, str_replace('-', '.', $version));

            expect($html)->not->toMatch('/\{[a-z]+\}/')
                ->and($html)->toContain('Stafe Development AB');
        }
    }

    foreach (['legal.terms', 'legal.dpa', 'legal.subprocessors'] as $route) {
        $this->get(route($route))
            ->assertSee('Tidigare versioner:')
            ->assertSee(route($route.'Version', ['version' => '1-8']), false)
            ->assertSee(route($route.'Version', ['version' => '1-7']), false);
    }

    $this->get('/villkor/version/1-6')->assertNotFound();
});

it('has no unfilled placeholders in the archived texts', function () {
    foreach (glob(base_path('docs/juridik/arkiv/*/*.md')) ?: [] as $file) {
        expect((string) file_get_contents($file))->not->toMatch('/\{[a-z]+\}/');
    }

    expect(glob(base_path('docs/juridik/arkiv/*/*.md')) ?: [])->toHaveCount(6);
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
