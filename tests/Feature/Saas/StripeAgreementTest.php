<?php

declare(strict_types=1);

use App\Http\Controllers\LegalPageController;
use App\Models\AuditLog;
use App\Models\Company;
use App\Modules\Saas\Livewire\StripePage;
use App\Modules\Saas\Stripe\Actions\ConnectStripe;
use App\Modules\Saas\Stripe\Models\StripeConnection;
use App\Support\Legal\AgreementVersion;
use Illuminate\Validation\ValidationException;
use Tests\Support\Saas;
use Tests\Support\SaasStripe;
use Tests\Support\StripeFake;

/*
 * Terms and DPA 1.9 (owner decision 2026-11-17): only 1.9 covers Stripe. An
 * existing company on an earlier version accepts 1.9 in the Stripe connect
 * form before 1.9 applies to everyone (2027-02-03); that moves the company to
 * 1.9 and is audited with versions and a fixed code only.
 */

beforeEach(function () {
    Saas::at('2026-12-10');
    config(['app.landing.hosted' => true]);
    $this->fake = StripeFake::install();
    [$this->owner, $this->company] = SaasStripe::company();
    l19OnVersion($this->company, '1.8');
});

function l19OnVersion(Company $company, ?string $version): void
{
    $company->forceFill(['agreement_version' => $version, 'agreement_accepted_at' => now()->subMonth()])->save();

    // The signed-in user keeps its current company loaded between Livewire calls in a test.
    auth()->user()?->unsetRelation('currentTeam');
}

function l19ConnectError(Closure $connect): string
{
    try {
        $connect();
    } catch (ValidationException $exception) {
        return (string) collect($exception->errors())->flatten()->first();
    }

    return '';
}

it('requires the 1.9 terms to connect Stripe for a company on an earlier version', function () {
    $error = l19ConnectError(fn () => app(ConnectStripe::class)($this->owner, $this->company, $this->fake->key));

    expect($error)->toBe('Godkänn villkoren och personuppgiftsbiträdesavtalet version 1.9 för att koppla Stripe.')
        ->and(StripeConnection::query()->count())->toBe(0)
        ->and($this->company->fresh()->agreement_version)->toBe('1.8')
        ->and($this->fake->log)->toBe([]);
});

it('moves the company to 1.9 when it accepts in the connect form, and audits ids and versions only', function () {
    app(ConnectStripe::class)($this->owner, $this->company, $this->fake->key, true);

    $company = $this->company->fresh();
    $log = AuditLog::query()->where('action', 'company.agreement_accepted')->sole();

    expect(LegalPageController::VERSION)->toBe('1.9')
        ->and($company->agreement_version)->toBe('1.9')
        ->and($company->agreement_accepted_by)->toBe($this->owner->id)
        ->and(substr((string) $company->agreement_accepted_at, 0, 10))->toBe('2026-12-10')
        ->and(StripeConnection::query()->sole()->status)->toBe(StripeConnection::ACTIVE)
        ->and($log->company_id)->toBe($company->id)
        ->and($log->payload)->toEqual(['from' => '1.8', 'to' => '1.9', 'via' => 'stripe']);
});

it('also asks a hosted company that has no recorded version', function () {
    l19OnVersion($this->company, null);

    expect(AgreementVersion::requiresOptIn($this->company->fresh()))->toBeTrue();

    app(ConnectStripe::class)($this->owner, $this->company->fresh(), $this->fake->key, true);

    expect(AuditLog::query()->where('action', 'company.agreement_accepted')->sole()->payload)->toEqual(['from' => null, 'to' => '1.9', 'via' => 'stripe']);
});

it('does not ask a company already on 1.9, a self-hosted installation, or anyone once 1.9 applies to all', function () {
    l19OnVersion($this->company, '1.9');
    expect(AgreementVersion::requiresOptIn($this->company->fresh()))->toBeFalse();

    l19OnVersion($this->company, '1.8');
    config(['app.landing.hosted' => false]);
    expect(AgreementVersion::requiresOptIn($this->company->fresh()))->toBeFalse();

    config(['app.landing.hosted' => true]);
    $this->travelTo(now('Europe/Stockholm')->setDate(2027, 2, 2)->setTime(23, 59));
    expect(AgreementVersion::requiresOptIn($this->company->fresh()))->toBeTrue();

    $this->travelTo(now('Europe/Stockholm')->setDate(2027, 2, 3)->setTime(0, 1));
    expect(AgreementVersion::requiresOptIn($this->company->fresh()))->toBeFalse();

    app(ConnectStripe::class)($this->owner, $this->company->fresh(), $this->fake->key);

    expect($this->company->fresh()->agreement_version)->toBe('1.8')
        ->and(AuditLog::query()->where('action', 'company.agreement_accepted')->exists())->toBeFalse();
});

it('shows the checkbox with links to the 1.9 terms only while the company needs it', function () {
    Livewire\Livewire::test(StripePage::class)
        ->assertSeeHtml('data-testid="stripe-agreement"')
        ->assertSeeHtml(route('legal.terms'))
        ->assertSeeHtml(route('legal.dpa'))
        ->assertSeeHtml(route('changelog').'#2026-12-05-villkor-1-9')
        ->assertSee('Vad som ändras i version 1.9')
        ->assertSee('i stället för från 3 februari 2027');

    l19OnVersion($this->company, '1.9');

    Livewire\Livewire::test(StripePage::class)->assertDontSeeHtml('data-testid="stripe-agreement"');
});

it('passes the box from the page to the connection, which stops without it', function () {
    Livewire\Livewire::test(StripePage::class)
        ->call('connect')
        ->assertDispatched('toast', message: 'Godkänn villkoren och personuppgiftsbiträdesavtalet version 1.9 för att koppla Stripe.', type: 'error');

    // Ticked, the agreement check passes and the next one (the key, emptied after every answer) answers.
    Livewire\Livewire::test(StripePage::class)
        ->set('acceptAgreement', true)
        ->call('connect')
        ->assertDispatched('toast', message: 'Nyckeln ska börja med rk_live_ och kopieras hel från Stripe.', type: 'error');

    expect(StripeConnection::query()->count())->toBe(0)
        ->and($this->company->fresh()->agreement_version)->toBe('1.8');
});

it('keeps the earlier version when the connection is refused after the check', function () {
    app(ConnectStripe::class)($this->owner, $this->company, $this->fake->key, true);
    [$other, $second] = SaasStripe::company();
    l19OnVersion($second, '1.8');

    $error = l19ConnectError(fn () => app(ConnectStripe::class)($other, $second, $this->fake->key, true));

    expect($error)->toContain('redan kopplat till ett annat företag')
        ->and($second->fresh()->agreement_version)->toBe('1.8')
        ->and(AuditLog::query()->where('action', 'company.agreement_accepted')->where('company_id', $second->id)->exists())->toBeFalse();
});

it('moves only the company that accepted, never another company', function () {
    $first = $this->company;
    [, $second] = SaasStripe::company();
    l19OnVersion($second, '1.8');

    app(ConnectStripe::class)($this->owner, $first, $this->fake->key, true);

    expect($first->fresh()->agreement_version)->toBe('1.9')
        ->and($second->fresh()->agreement_version)->toBe('1.8');
});

it('records an acceptance once, on the locked row, without changing the caller\'s model', function () {
    $stale = $this->company;

    AgreementVersion::accept($stale, $this->owner, 'stripe');
    AgreementVersion::accept($stale, $this->owner, 'stripe');

    expect($stale->agreement_version)->toBe('1.8')
        ->and($stale->fresh()->agreement_version)->toBe('1.9')
        ->and(AuditLog::query()->where('action', 'company.agreement_accepted')->count())->toBe(1);
});
