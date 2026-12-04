<?php

declare(strict_types=1);

use App\Modules\Payroll\Actions\ImportPayrollRules;
use App\Modules\Payroll\Actions\PayrollRuns;
use App\Modules\Payroll\Domain\Engine\PayrollBlockedException;
use App\Modules\Payroll\Domain\Rules\MissingPayrollRuleException;
use App\Modules\Payroll\Domain\Rules\RuleSet;
use App\Modules\Payroll\Domain\Tax\WithholdingTax;
use App\Modules\Payroll\Models\PayCode;
use App\Modules\Payroll\Models\PayrollRuleVersion;
use App\Modules\Payroll\Models\Payslip;
use App\Modules\Payroll\Support\RulePresenter;
use App\Modules\Payroll\Support\Tax\TaxTableFile;
use App\Modules\Payroll\Support\Tax\TaxTableImporter;
use App\Modules\Payroll\Support\Tax\TaxTableLookup;
use App\Modules\Payroll\Support\Tax\TaxTableOpenData;
use App\Modules\Payroll\Support\YearReadiness;
use App\Support\Luhn;
use App\Support\Tenancy\CurrentCompany;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\Support\Bookkeeping;
use Tests\Support\Payroll;

/*
 * The seventh column of the tax tables. Skatteverket announces a new column
 * from 1 January 2027 for pay to people born 1960; the 2023 tables had a
 * seventh column with another meaning. Every number below is synthetic
 * (tests/Fixtures/payroll/skattetabell-2027-syntetisk-7-kolumner.txt), never
 * Skatteverket's real tables.
 */

function sevenColumnTable(): string
{
    return (string) file_get_contents(base_path('tests/Fixtures/payroll/skattetabell-2027-syntetisk-7-kolumner.txt'));
}

/**
 * @return list<array<string, string>>
 */
function sevenColumnOpenData(string $year = '2027'): array
{
    return [
        ['år' => $year, 'tabellnr' => '33', 'antal dgr' => '30B', 'inkomst fr.o.m.' => '1', 'inkomst t.o.m.' => '20000', 'kolumn 1' => '0', 'kolumn 2' => '0', 'kolumn 3' => '0', 'kolumn 4' => '0', 'kolumn 5' => '0', 'kolumn 6' => '0', 'kolumn 7' => '0'],
        ['år' => $year, 'tabellnr' => '33', 'antal dgr' => '30B', 'inkomst fr.o.m.' => '20001', 'inkomst t.o.m.' => '60000', 'kolumn 1' => '7777', 'kolumn 2' => '6666', 'kolumn 3' => '5555', 'kolumn 4' => '4444', 'kolumn 5' => '3333', 'kolumn 6' => '2222', 'kolumn 7' => '1111'],
        ['år' => $year, 'tabellnr' => '33', 'antal dgr' => '30%', 'inkomst fr.o.m.' => '60001', 'inkomst t.o.m.' => '', 'kolumn 1' => '50', 'kolumn 2' => '50', 'kolumn 3' => '50', 'kolumn 4' => '50', 'kolumn 5' => '50', 'kolumn 6' => '50', 'kolumn 7' => '45'],
    ];
}

/** A synthetic personal number for someone born on 15 June of the year. */
function bornIn(int $year): string
{
    $tenDigits = substr((string) $year, 2).'0615123';

    return substr((string) $year, 0, 2).$tenDigits.Luhn::checkDigit($tenDigits);
}

/** A test version of the 2027 column rule, verified only here when asked. */
function columnRule2027(bool $verified = true): PayrollRuleVersion
{
    $rule = PayrollRuleVersion::create(['key' => 'tax.table_column_by_birth_year', 'valid_from' => '2027-01-01', 'valid_to' => '2027-12-31', 'value' => ['bands' => [['born_from' => 1960, 'born_to' => 1960, 'column' => 7, 'replaces' => [1, 3]]]], 'source_url' => 'https://example.test']);

    if ($verified) {
        $rule->forceFill(['verified_by' => 'Testperson', 'verified_at' => now()])->save();
    }

    return $rule;
}

it('reads a seventh column from the text file only when its layout is known', function () {
    $rows = TaxTableFile::parse(sevenColumnTable(), allowSeventhColumn: true);
    $seventh = array_values(array_filter($rows, fn (array $row): bool => $row['column_no'] === 7));

    expect($rows)->toHaveCount(21)
        ->and(array_column($seventh, 'value'))->toBe([0, 1111, 45])
        ->and($seventh[2]['value_type'])->toBe('PERCENT')
        ->and(fn () => TaxTableFile::parse(sevenColumnTable()))->toThrow(InvalidArgumentException::class, 'seventh column')
        ->and(fn () => TaxTableFile::parse(sevenColumnTable()."30B34      1           0    0    0    0    0    0\n", allowSeventhColumn: true))->toThrow(InvalidArgumentException::class, 'Line 4');
});

it('keeps six-column files as before', function () {
    expect(TaxTableFile::parse((string) file_get_contents(base_path('tests/Fixtures/payroll/skattetabell-2027-syntetisk-tabell-33.txt'))))->toHaveCount(18);
});

it('never reads trailing spaces as a seventh column of zeros', function () {
    $padded = implode("\n", array_map(fn (string $line): string => "{$line}     ", explode("\n", trim((string) file_get_contents(base_path('tests/Fixtures/payroll/skattetabell-2027-syntetisk-tabell-33.txt'))))))."\n";
    $rows = TaxTableFile::parse($padded, allowSeventhColumn: true);

    expect($rows)->toHaveCount(18)
        ->and(array_unique(array_column($rows, 'column_no')))->toBe([1, 2, 3, 4, 5, 6])
        ->and(app(TaxTableImporter::class)->import(2027, 'mellanslag.txt', $padded))->toBe(['rows' => 18, 'tables' => 1]);
});

it('imports a seven-column text file for 2023, whose layout Skatteverket published, but not yet for 2027', function () {
    expect(app(TaxTableImporter::class)->import(2023, 'syntetisk.txt', sevenColumnTable()))->toBe(['rows' => 21, 'tables' => 1])
        ->and(app(TaxTableLookup::class)->row(2023, 33, 7, 30_000)['value'])->toBe(1111)
        ->and(fn () => app(TaxTableImporter::class)->import(2027, 'syntetisk.txt', sevenColumnTable()))->toThrow(InvalidArgumentException::class, 'open data');

    $path = base_path('tests/Fixtures/payroll/skattetabell-2027-syntetisk-7-kolumner.txt');

    expect(Artisan::call('payroll:import-tax-tables', ['year' => 2027, 'file' => $path]))->toBe(1)
        ->and(Artisan::output())->toContain('--download');
});

it('imports the 2027 tables with a seventh column from Skatteverket\'s open data', function () {
    Http::fake([TaxTableOpenData::URL.'*' => Http::sequence()
        ->push(['resultCount' => 3, 'offset' => 0, 'results' => sevenColumnOpenData()])
        ->push(['resultCount' => 3, 'offset' => 0, 'results' => sevenColumnOpenData()])]);

    expect(app(TaxTableOpenData::class)->fetch(2027))->toBe(sevenColumnTable())
        ->and(Artisan::call('payroll:import-tax-tables', ['year' => 2027, '--download' => true]))->toBe(0)
        ->and(Artisan::output())->toContain('1 tabeller med 21 rader är inlästa för 2027')
        ->and(app(TaxTableLookup::class)->row(2027, 33, 7, 30_000)['value'])->toBe(1111)
        ->and(app(TaxTableLookup::class)->row(2027, 33, 1, 30_000)['value'])->toBe(7777);
});

it('refuses open data where only some rows have a seventh column', function () {
    $rows = sevenColumnOpenData();
    $rows[1]['kolumn 7'] = '';
    Http::fake([TaxTableOpenData::URL.'*' => Http::response(['resultCount' => 3, 'offset' => 0, 'results' => $rows])]);

    expect(fn () => app(TaxTableOpenData::class)->fetch(2027))->toThrow(InvalidArgumentException::class, 'seventh column');
});

describe('the column for people born 1960 from 2027', function () {
    it('turns the salary columns 1 and 3 into 7 for people born 1960, and leaves everyone else\'s card column', function (int $born, int $card, int $expected) {
        columnRule2027();
        $rules = RuleSet::for(CarbonImmutable::parse('2027-01-25'));

        expect(app(WithholdingTax::class)->column($card, CarbonImmutable::create($born, 6, 15), $rules)['column'])->toBe($expected);
    })->with([
        'born 1960, card column 1' => [1960, 1, 7],
        'born 1960, card column 3' => [1960, 3, 7],
        'born 1959, card column 3' => [1959, 3, 3],
        'born 1959, card column 2' => [1959, 2, 2],
        'born 1961, card column 1' => [1961, 1, 1],
        'born 1961, card column 6' => [1961, 6, 6],
    ]);

    it('never converts another card column for people born 1960: the payslip is blocked', function (int $card) {
        columnRule2027();
        $rules = RuleSet::for(CarbonImmutable::parse('2027-01-25'));

        expect(fn () => app(WithholdingTax::class)->column($card, CarbonImmutable::create(1960, 6, 15), $rules))
            ->toThrow(PayrollBlockedException::class, "Kolumn {$card} på anställdkortet kan inte räknas om automatiskt för en person född 1960 när lönen betalas ut 2027.");
    })->with([
        'card column 2' => [2],
        'card column 4' => [4],
        'card column 5' => [5],
        'card column 6' => [6],
        'card column 8' => [8],
        'card column 9' => [9],
    ]);

    it('has no rate for a column the checked one-off rule lacks, and says so', function (int $column) {
        PayrollRuleVersion::create(['key' => 'tax.rounding', 'valid_from' => '2026-01-01', 'value' => ['mode' => 'DOWN_TO_KRONA'], 'source_url' => 'https://example.test'])
            ->forceFill(['verified_by' => 'Testperson', 'verified_at' => now()])->save();
        PayrollRuleVersion::create(['key' => 'tax.one_off', 'valid_from' => '2026-01-01', 'value' => ['columns' => ['1' => [[0, null, 3000]]]], 'source_url' => 'https://example.test'])
            ->forceFill(['verified_by' => 'Testperson', 'verified_at' => now()])->save();
        $rules = RuleSet::for(CarbonImmutable::parse('2027-01-25'));

        expect(fn () => app(WithholdingTax::class)->oneOff(1_000_000, 36_000_000, $column, $rules))
            ->toThrow(PayrollBlockedException::class, "ingen procentsats för kolumn {$column} för utbetalningsdagen 2027-01-25");
    })->with([7, 8, 9]);

    it('leaves 2026 as it was: the card\'s column, also for people born 1960', function (int $born, int $card) {
        columnRule2027();
        $rules = RuleSet::for(CarbonImmutable::parse('2026-12-25'));

        expect(app(WithholdingTax::class)->column($card, CarbonImmutable::create($born, 6, 15), $rules))->toBe(['column' => $card, 'rule' => null]);
    })->with([
        'born 1960' => [1960, 1],
        'born 1959' => [1959, 3],
        'born 1961' => [1961, 1],
    ]);

    it('is not used before a company has checked it', function () {
        columnRule2027(verified: false);
        $rules = RuleSet::for(CarbonImmutable::parse('2027-01-25'));

        expect(fn () => app(WithholdingTax::class)->column(1, CarbonImmutable::create(1961, 6, 15), $rules))->toThrow(MissingPayrollRuleException::class)
            ->and($rules->missing())->toContain('tax.table_column_by_birth_year');
    });

    it('is in the 2027 rule file, unverified, with its source', function () {
        $rule = collect(ImportPayrollRules::file(2027)['rules'])->firstWhere('key', 'tax.table_column_by_birth_year');

        expect($rule['value']['bands'])->toBe([['born_from' => 1960, 'born_to' => 1960, 'column' => 7, 'replaces' => [1, 3]]])
            ->and($rule['value']['note'])->toContain('prop. 2026/27:1')->toContain('mid-way')
            ->and($rule['source_url'])->toStartWith('https://www.skatteverket.se/')
            ->and($rule['source_quote'])->toContain('födda 1960')
            ->and($rule['source_read_on'])->toBe('2026-12-04')
            ->and(collect(ImportPayrollRules::file(2026)['rules'])->firstWhere('key', 'tax.table_column_by_birth_year'))->toBeNull()
            ->and(RulePresenter::name('tax.table_column_by_birth_year'))->toBe('Skattetabellens kolumn efter födelseår')
            ->and(RulePresenter::lines('tax.table_column_by_birth_year', $rule['value']))->toBe(['Födda 1960: kolumn 7 i stället för kolumn 1, 3']);
    });

    it('shows the rule in the 2027 year view to be checked', function () {
        [, $company] = Bookkeeping::company();
        app(ImportPayrollRules::class)(2027);

        $row = collect(CurrentCompany::run($company, fn () => YearReadiness::for(2027))['rows'])->firstWhere('key', 'tax.table_column_by_birth_year');

        expect($row['status'])->toBe(YearReadiness::UNVERIFIED)
            ->and(collect(CurrentCompany::run($company, fn () => YearReadiness::for(2026))['rows'])->firstWhere('key', 'tax.table_column_by_birth_year'))->toBeNull();
    });
});

describe('a run paid in January 2027', function () {
    beforeEach(function () {
        $this->travelTo(CarbonImmutable::parse('2027-01-10 10:00:00'));
        [$this->owner, $this->company] = Bookkeeping::company();
        Payroll::setUp($this->company, $this->owner);
        CurrentCompany::set($this->company);
        $this->actingAs($this->owner);
        Http::fake([TaxTableOpenData::URL.'*' => Http::response(['resultCount' => 3, 'offset' => 0, 'results' => sevenColumnOpenData()])]);
        app(TaxTableImporter::class)->import(2027, 'skatteverket-oppna-data-2027.txt', (string) app(TaxTableOpenData::class)->fetch(2027), fromOpenData: true);
        $this->runs = app(PayrollRuns::class);
    });

    it('withholds by column 7 for someone born 1960 and by the card\'s column for someone born 1961', function () {
        columnRule2027();
        Payroll::employee($this->owner, $this->company, ['personal_number' => bornIn(1960), 'first_name' => 'Sextio']);
        Payroll::employee($this->owner, $this->company, ['personal_number' => bornIn(1961), 'first_name' => 'Sextioett']);
        $run = $this->runs->create($this->owner, $this->company, '2026-12', CarbonImmutable::parse('2027-01-25'));

        $this->runs->calculate($this->owner, $run);
        $payslips = Payslip::query()->with('employee')->get()->keyBy(fn (Payslip $payslip): string => (string) $payslip->employee?->first_name);

        expect($payslips['Sextio']->tax_explanation['column'])->toBe(7)
            ->and($payslips['Sextio']->tax_explanation['card_column'])->toBe(1)
            ->and($payslips['Sextio']->tax_ore->ore)->toBe(111_100)
            ->and($payslips['Sextioett']->tax_explanation['column'])->toBe(1)
            ->and($payslips['Sextioett']->tax_explanation)->not->toHaveKey('card_column')
            ->and($payslips['Sextioett']->tax_ore->ore)->toBe(777_700);
    });

    it('is blocked, naming the rule, while the 2027 column rule is not checked', function () {
        columnRule2027(verified: false);
        Payroll::employee($this->owner, $this->company, ['personal_number' => bornIn(1961)]);
        $run = $this->runs->create($this->owner, $this->company, '2026-12', CarbonImmutable::parse('2027-01-25'));

        expect(fn () => $this->runs->calculate($this->owner, $run))->toThrow(ValidationException::class, 'Skattetabellens kolumn efter födelseår');
    });

    it('blocks the payslip of someone born 1960 whose card has a column that is not for salary', function () {
        columnRule2027();
        Payroll::employee($this->owner, $this->company, ['personal_number' => bornIn(1960), 'first_name' => 'Sextio', 'last_name' => 'Pension', 'tax_column' => 2]);
        $run = $this->runs->create($this->owner, $this->company, '2026-12', CarbonImmutable::parse('2027-01-25'));

        try {
            $this->runs->calculate($this->owner, $run);
            $this->fail('The run should be blocked.');
        } catch (ValidationException $exception) {
            expect($exception->errors()['run'])->toBe(['Sextio Pension: Kolumn 2 på anställdkortet kan inte räknas om automatiskt för en person född 1960 när lönen betalas ut 2027. Kontrollera kolumnen mot Skatteverkets tabell för 2027.']);
        }
    });

    it('names the missing one-off column instead of an empty list of unchecked rules', function () {
        columnRule2027();
        $employee = Payroll::employee($this->owner, $this->company, ['personal_number' => bornIn(1960), 'first_name' => 'Sextio', 'last_name' => 'Bonus']);
        $run = $this->runs->create($this->owner, $this->company, '2026-12', CarbonImmutable::parse('2027-01-25'));
        $this->runs->addInput($this->owner, $run->fresh(), ['employee_id' => $employee->id, 'pay_code_id' => PayCode::query()->where('code', 'BONUS')->value('id'), 'amount' => '10 000']);

        try {
            $this->runs->calculate($this->owner, $run->fresh());
            $this->fail('The run should be blocked.');
        } catch (ValidationException $exception) {
            $messages = implode(' ', $exception->errors()['run']);

            expect($messages)->toContain('Sextio Bonus: Regeln Skatt på engångsbelopp har ingen procentsats för kolumn 7 för utbetalningsdagen 2027-01-25')
                ->and($messages)->not->toContain('0 regler är inte kontrollerade')
                ->and($exception->errors())->not->toHaveKey('rules');
        }
    });
});
