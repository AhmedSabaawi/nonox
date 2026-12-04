<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Console;

use App\Models\FiscalYear;
use App\Modules\Inventory\Models\Shipment;
use App\Support\Tenancy\CompanyScope;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

/**
 * Retention of shipments (ADR-081 E14), in every company whether or not Lager
 * is on now. A shipped shipment keeps its recipient copy, carrier and tracking
 * number until the end of the seventh calendar year after the calendar year
 * in which the fiscal year that contains the shipping date ended (BFL 7 kap.
 * 2 §), then those three fields are emptied; packages, quantities, batches and
 * serial numbers stay. Without a fiscal year that contains the date, the
 * fiscal year is taken to end two years after shipping, the latest a fiscal
 * year of up to 18 months (BFL 3 kap. 3 §) can end, so nothing is emptied
 * early. A cancelled shipment that never left is deleted 90 days after it was
 * cancelled.
 *
 * TODO(legal-verify): seven years assumes the delivery note is räkenskapsinformation (BFL 7 kap. 2 §).
 */
class PruneShipmentsCommand extends Command
{
    public const int CANCELLED_RETENTION_DAYS = 90;

    public const int SHIPPED_RETENTION_YEARS = 7;

    protected $signature = 'inventory:prune-shipments';

    protected $description = 'Gallrar mottagaruppgifter på gamla försändelser och makulerade försändelser.';

    public function handle(): int
    {
        $now = CarbonImmutable::now();
        $cancelledBefore = $now->subDays(self::CANCELLED_RETENTION_DAYS);
        // A fiscal year never ends before the year of its own dates, so only shipments sent before 1 January of (this year - 7) can be past retention.
        $candidatesBefore = $now->startOfYear()->subYears(self::SHIPPED_RETENTION_YEARS);
        // Kept to 31 December of (end year + 7): past it when the fiscal year ended in this year - 8 or earlier.
        $lastPrunableEndYear = $now->year - self::SHIPPED_RETENTION_YEARS - 1;

        $this->info("Emptying recipient data on shipments whose fiscal year ended in {$lastPrunableEndYear} or earlier...");

        $anonymised = 0;

        // Retention runs across companies: only rows past their retention are touched.
        CompanyScope::bypass(function () use ($candidatesBefore, $lastPrunableEndYear, &$anonymised): void {
            Shipment::query()
                ->select(['id', 'company_id', 'shipped_at'])
                ->where('status', Shipment::SHIPPED)
                ->where('shipped_at', '<', $candidatesBefore)
                ->where(fn ($query) => $query->whereNotNull('ship_to')->orWhereNotNull('carrier')->orWhereNotNull('tracking_number'))
                ->chunkById(500, function (Collection $shipments) use ($lastPrunableEndYear, &$anonymised): void {
                    $fiscalYears = FiscalYear::query()
                        ->select(['company_id', 'start_date', 'end_date'])
                        ->whereIn('company_id', $shipments->pluck('company_id')->unique()->values())
                        ->get()
                        ->groupBy('company_id');

                    $due = $shipments
                        ->filter(fn (Shipment $shipment): bool => self::fiscalYearEndYear($shipment, $fiscalYears->get($shipment->company_id, collect())) <= $lastPrunableEndYear)
                        ->pluck('id');

                    if ($due->isEmpty()) {
                        return;
                    }

                    $anonymised += Shipment::query()
                        ->whereKey($due->all())
                        ->update(['ship_to' => null, 'carrier' => null, 'tracking_number' => null]);
                });
        });

        $deleted = CompanyScope::bypass(fn (): int => (int) Shipment::query()
            ->where('status', Shipment::CANCELLED)
            ->where('updated_at', '<', $cancelledBefore)
            ->delete());

        $this->comment("Emptied {$anonymised} shipments and deleted {$deleted} cancelled shipments.");

        return self::SUCCESS;
    }

    /**
     * The calendar year in which the fiscal year containing the shipping date
     * ended; the shipping year + 2 (the latest an 18-month fiscal year can end)
     * when the company has no such fiscal year.
     *
     * @param  Collection<int, FiscalYear>  $fiscalYears
     */
    private static function fiscalYearEndYear(Shipment $shipment, Collection $fiscalYears): int
    {
        /** @var CarbonImmutable $shippedAt */
        $shippedAt = $shipment->shipped_at;
        $day = $shippedAt->toDateString();

        $fiscalYear = $fiscalYears->first(fn (FiscalYear $year): bool => $year->start_date->toDateString() <= $day && $year->end_date->toDateString() >= $day);

        return $fiscalYear instanceof FiscalYear ? $fiscalYear->end_date->year : $shippedAt->year + 2;
    }
}
