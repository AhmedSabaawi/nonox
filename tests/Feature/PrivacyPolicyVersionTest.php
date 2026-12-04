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
    config(['app.landing.archived_operators' => [
        '1.8' => ['name' => 'Exempeldrift AB', 'org_number' => '556000-0000', 'address' => 'Exempelgatan 1, 111 11 Exempelstad', 'email' => 'drift@example.test'],
        '1.7' => ['name' => 'Exempeldrift AB', 'org_number' => '556000-0000', 'address' => 'Exempelgatan 1, 111 11 Exempelstad', 'email' => 'drift@example.test'],
    ]]);

    foreach (['legal.termsVersion', 'legal.dpaVersion', 'legal.subprocessorsVersion'] as $route) {
        foreach (['1-7', '1-8'] as $version) {
            $this->get(route($route, ['version' => $version]))
                ->assertOk()
                ->assertSee('Version '.str_replace('-', '.', $version).' · gäller från 2027-01-18')
                ->assertSee('Arkiverad version.');

            $document = ['legal.termsVersion' => 'terms', 'legal.dpaVersion' => 'dpa', 'legal.subprocessorsVersion' => 'subprocessors'][$route];
            $html = LegalPageController::archivedHtml($document, str_replace('-', '.', $version));

            expect($html)->not->toMatch('/\{[a-z]+\}/')
                ->and($html)->toContain('Exempeldrift AB');

            if ($document !== 'subprocessors') {
                expect($html)->toContain('Exempeldrift AB (org.nr 556000-0000)');
            }

            if ($document === 'terms') {
                expect($html)->toContain('Kontakt: Exempeldrift AB, Exempelgatan 1, 111 11 Exempelstad, ')->toContain('drift@example.test');
            }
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

it('has no placeholders in the archived texts other than the operator of that version', function () {
    foreach (glob(base_path('docs/juridik/arkiv/*/*.md')) ?: [] as $file) {
        $text = str_replace(LegalPageController::ARCHIVE_PLACEHOLDERS, '', (string) file_get_contents($file));

        expect($text)->not->toMatch('/\{[a-z]+\}/');
    }

    expect(glob(base_path('docs/juridik/arkiv/*/*.md')) ?: [])->toHaveCount(6);
});

it('names no operator in the repository: the archived versions and the fallback are neutral', function () {
    config(['app.landing.archived_operators' => [], 'app.landing.company_name' => null, 'app.landing.org_number' => null, 'app.landing.company_address' => null]);

    $sources = [
        ...(glob(base_path('docs/juridik/arkiv/*/*.md')) ?: []),
        app_path('Http/Controllers/LegalPageController.php'),
        base_path('docs/gdpr/registerforteckning.md'),
    ];

    foreach ($sources as $file) {
        expect((string) file_get_contents($file))->not->toMatch('/\b[A-ZÅÄÖ][\wåäö-]* (Development|Group|Sweden) AB\b/u')
            ->not->toMatch('/\b\d{6}-\d{4}\b/');
    }

    $html = LegalPageController::archivedHtml('terms', '1.8');

    expect($html)->toContain('som driftbolaget driftar')
        ->and($html)->toContain('Kontakt: driftbolaget, kontaktuppgifterna på webbplatsen.')
        ->not->toContain('({orgnr})')
        ->not->toContain('()');

    $this->get(route('legal.terms'))->assertOk()->assertSee('som driftbolaget driftar')->assertDontSee('driftbolaget ()');
});

it('names the configured operator on the current pages', function () {
    config(['app.landing.company_name' => 'Exempel Drift AB', 'app.landing.org_number' => '556000-0000', 'app.landing.company_address' => 'Gatan 1, 111 11 Stockholm']);

    $this->get(route('legal.terms'))->assertOk()
        ->assertSee('som Exempel Drift AB (org.nr 556000-0000) driftar')
        ->assertSee('Kontakt: Exempel Drift AB, Gatan 1, 111 11 Stockholm');
    $this->get(route('legal.privacy'))->assertOk()->assertSee('Exempel Drift AB (org.nr 556000-0000) behandlar');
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
