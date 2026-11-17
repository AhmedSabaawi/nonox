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
 * the hosted service has accepted (companies.agreement_version, set by
 * CreateCompany), and the early opt-in to the current version.
 *
 * A new company accepts LegalPageController::VERSION when it is created. An
 * existing company moves to it on LegalPageController::EFFECTIVE, 60 days
 * after the notice (villkor §12), without doing anything. Before that day a
 * feature that only the current version covers (Stripe in NONOX Connect,
 * version 1.9) asks for the current version to be accepted with a checkbox;
 * accepting it moves the whole company to that version at once.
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

        return version_compare((string) ($company->agreement_version ?? '0'), LegalPageController::VERSION, '<');
    }

    /** From EFFECTIVE the current version applies to every customer, accepted or not. */
    public static function currentAppliesToAll(): bool
    {
        $today = CarbonImmutable::now('Europe/Stockholm')->toDateString();

        return $today >= LegalPageController::EFFECTIVE;
    }

    /**
     * Moves the company to the current version. Called inside the caller's
     * transaction; the audit entry holds versions and a fixed code only.
     */
    public static function accept(Company $company, User $user, string $via): void
    {
        $previous = $company->agreement_version;

        $company->forceFill([
            'agreement_accepted_at' => now(),
            'agreement_version' => LegalPageController::VERSION,
            'agreement_accepted_by' => $user->id,
        ])->save();

        Audit::record('company.agreement_accepted', $company, [
            'from' => $previous,
            'to' => LegalPageController::VERSION,
            'via' => $via,
        ], $company, $user);
    }
}
