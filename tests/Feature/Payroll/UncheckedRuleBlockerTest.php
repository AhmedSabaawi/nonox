<?php

declare(strict_types=1);

use App\Modules\Payroll\Actions\PayrollRuns;
use App\Modules\Payroll\Actions\SaveEmployee;
use App\Modules\Payroll\Models\PayrollRuleVersion;
use App\Support\Tenancy\CurrentCompany;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Tests\Support\Bookkeeping;
use Tests\Support\Payroll;

/*
 * A rule a payslip needs that exists but is not checked, and is not one of
 * the keys every run needs (here tax.side_income): the run names it with its
 * Swedish name and links to Lön → Regler, never "0 regler" with an empty
 * list. Test values only.
 */

it('names an unchecked rule outside the checklist and links to the rules page', function () {
    $this->travelTo(CarbonImmutable::parse('2026-05-10 10:00:00'));
    [$owner, $company] = Bookkeeping::company();
    Payroll::setUp($company, $owner);
    CurrentCompany::set($company);
    $this->actingAs($owner);
    PayrollRuleVersion::create(['key' => 'tax.side_income', 'valid_from' => '2026-01-01', 'value' => ['bp' => 3000], 'source_url' => 'https://example.test']);
    Payroll::employee($owner, $company, ['first_name' => 'Sido', 'last_name' => 'Inkomst', 'withholding_basis' => SaveEmployee::WITHHOLDING_SIDE_INCOME, 'tax_table' => '', 'tax_column' => '']);
    $runs = app(PayrollRuns::class);
    $run = $runs->create($owner, $company, '2026-05');

    try {
        $runs->calculate($owner, $run);
        $this->fail('The run should be blocked.');
    } catch (ValidationException $exception) {
        expect($exception->errors()['run'])->toBe(["Sido Inkomst: Regeln Skatt på sidoinkomst är inte kontrollerad för {$run->payment_date->toDateString()}. Kontrollera den under Lön → Regler."])
            ->and($exception->errors()['rules'])->toBe([$run->payment_date->toDateString()]);
    }
});
