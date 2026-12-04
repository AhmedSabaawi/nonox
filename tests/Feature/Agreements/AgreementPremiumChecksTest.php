<?php

declare(strict_types=1);

use App\Modules\Agreements\Actions\AgreementSetup;
use App\Modules\Agreements\Actions\VerifyAgreementVersion;
use App\Modules\Agreements\AgreementsModule;
use App\Modules\Agreements\Domain\AgreementFileValidator;
use App\Modules\Agreements\Models\AgreementRuleVersion;
use App\Modules\ModuleManager;
use App\Modules\Payroll\Actions\PayrollRuns;
use App\Modules\Payroll\Domain\Rules\RuleSet;
use App\Modules\Payroll\Livewire\PayrollRules;
use App\Modules\Payroll\Models\Employment;
use App\Modules\Payroll\Models\PayCode;
use App\Modules\Payroll\Models\PayrollRuleVersion;
use App\Modules\Payroll\Models\PayslipLine;
use App\Support\Tenancy\CurrentCompany;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\Bookkeeping;
use Tests\Support\Payroll;

/*
 * The premium rules a collective agreement points at (pension.saf_lo,
 * pension.itp1, insurance.fora.*) are payroll rule versions that change every
 * year. A company must be able to check a new version under Lön → Regler,
 * or its runs with that agreement would stay blocked. Test values only.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-05-10 10:00:00'));
    [$this->owner, $this->company] = Bookkeeping::company();
    Payroll::setUp($this->company, $this->owner);
    Payroll::agreementPremiums();
    app(ModuleManager::class)->enable(AgreementsModule::KEY, $this->company, $this->owner);
    CurrentCompany::set($this->company);
    $this->actingAs($this->owner);
    $anna = Payroll::employee($this->owner, $this->company);
    $setup = app(AgreementSetup::class);
    $binding = $setup->saveBinding($this->owner, $this->company, ['agreement_key' => 'visita-hrf-grona-riks', 'variant' => 'MEMBER', 'bound_from' => '2025-01-01']);
    $setup->saveEmployment($this->owner, $this->company, Employment::query()->where('employee_id', $anna->id)->sole(), ['collective_agreement_id' => $binding->id, 'agreement_group' => '2']);
    app(VerifyAgreementVersion::class)($this->owner, $this->company, AgreementRuleVersion::query()->where('agreement_key', 'visita-hrf-grona-riks')->where('variant', 'MEMBER')->sole());
});

it('knows every premium rule an agreement file may point at', function () {
    expect(RuleSet::AGREEMENT_KEYS)->toBe([...AgreementFileValidator::PENSION_RULES, ...AgreementFileValidator::INSURANCE_RULES]);
});

it('lets the company check a new SAF-LO version under Lön → Regler, and the run then uses it', function () {
    PayrollRuleVersion::query()->where('key', 'pension.saf_lo')->sole()->forceFill(['valid_to' => '2026-04-30'])->save();
    $new = PayrollRuleVersion::create(['key' => 'pension.saf_lo', 'valid_from' => '2026-05-01', 'value' => [...Payroll::AGREEMENT_RULES['pension.saf_lo'], 'below_bp' => 500], 'source_url' => 'https://example.test']);
    $runs = app(PayrollRuns::class);
    $run = $runs->create($this->owner, $this->company, '2026-05');
    $date = $run->payment_date->toDateString();

    expect(fn () => $runs->calculate($this->owner, $run->fresh()))->toThrow(ValidationException::class, 'Regeln Avtalspension SAF-LO, premier som Gröna Riks hänvisar till är inte kontrollerad');

    Livewire::test(PayrollRules::class)
        ->set('date', $date)
        ->assertSee('Avtalspension SAF-LO, premier')
        ->assertSee('5 % på lön upp till 7,5 inkomstbasbelopp per år')
        ->assertSee('Avtalsförsäkringar via Fora, arbetare')
        ->assertSee('Omställningsstöd (TSL) 0,34 %, med hängavtal 0,74 %, på lön upp till 7,5 prisbasbelopp per år')
        ->call('check', $new->id, 'day')
        ->set('confirmed', true)
        ->call('verify')
        ->assertHasNoErrors();

    $runs->calculate($this->owner, $run->fresh());

    expect((int) PayslipLine::query()->where('pay_code_id', PayCode::query()->where('code', 'TJANSTEPENSION')->value('id'))->sum('amount_ore'))->toBe(160_000);
});

it('does not show the premium rules in the year view or count them as missing for companies without an agreement', function () {
    expect(RuleSet::for(CarbonImmutable::parse('2026-05-25'))->missing())->not->toContain('pension.saf_lo')
        ->and(RuleSet::shownKeys(['pension.saf_lo']))->not->toContain('pension.saf_lo')
        ->and(RuleSet::shownKeys(['pension.saf_lo'], withAgreementKeys: true))->toContain('pension.saf_lo');
});
