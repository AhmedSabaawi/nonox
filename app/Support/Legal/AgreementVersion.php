<?php

declare(strict_types=1);

namespace App\Support\Legal;

use App\Http\Controllers\LegalPageController;
use App\Models\Company;
use App\Models\User;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;

/**
 * Which version of the terms and the data processing agreement a company on
 * the hosted service has explicitly accepted, and the early opt-in to the
 * current version.
 *
 * companies.agreement_version means "explicitly accepted": the version a
 * person ticked when the company was created (CreateCompany) or later in an
 * opt-in like this one. It is not the version that applies today. A notice
 * moves an existing company to a new version on its EFFECTIVE date without
 * anyone ticking anything, and that move is not written to the column; the
 * version that applies follows from the column and the dates in
 * LegalPageController.
 *
 * Before LegalPageController::EFFECTIVE, a feature that only the current
 * version covers (Stripe in NONOX Connect, version 1.9) asks for the current
 * version to be accepted with a checkbox; accepting it moves the whole
 * company to that version at once.
 */
final class AgreementVersion
{
    /** Whether the company has to accept the current version before a feature only it covers. */
    public static function requiresOptIn(Company $company): bool
    {
        if (! config('app.landing.hosted')) {
            return false;
        }

        if (self::currentAppliesToAll()) {
            return false;
        }

        return self::isOlder($company->agreement_version);
    }

    /** From EFFECTIVE the current version applies to every customer, accepted or not. */
    public static function currentAppliesToAll(): bool
    {
        $today = CarbonImmutable::now('Europe/Stockholm')->toDateString();

        return $today >= LegalPageController::EFFECTIVE;
    }

    /**
     * Records that the company accepted the current version. Called inside
     * the caller's transaction: the company row is locked and read again, so
     * two acceptances at once write one entry, and the caller's model is not
     * changed (a rollback leaves nothing stale in memory). The audit entry
     * holds versions and a fixed code only.
     */
    public static function accept(Company $company, User $user, string $via): void
    {
        $locked = Company::query()->whereKey($company->getKey())->lockForUpdate()->firstOrFail();
        $previous = $locked->agreement_version;

        if (! self::isOlder($previous)) {
            return;
        }

        $locked->forceFill([
            'agreement_accepted_at' => now(),
            'agreement_version' => LegalPageController::VERSION,
            'agreement_accepted_by' => $user->id,
        ])->save();

        Audit::record('company.agreement_accepted', $locked, [
            'from' => $previous,
            'to' => LegalPageController::VERSION,
            'via' => $via,
        ], $locked, $user);
    }

    private static function isOlder(?string $version): bool
    {
        return version_compare((string) ($version ?? '0'), LegalPageController::VERSION, '<');
    }
}
