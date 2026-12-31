<?php

namespace App\Actions\Contributions;

use App\Enums\ContributionType;
use App\Models\Community;
use App\Models\ContributionReport;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

class GenerateContributionReports
{
    /**
     * Generate (or replace) the defaulter report for a community and reference month.
     */
    public function handle(Community $community, CarbonInterface $referenceMonth): ContributionReport
    {
        $referenceMonth = $referenceMonth->copy()->startOfMonth();

        $totalMembers = $community->members()
            ->where(function ($query) use ($referenceMonth): void {
                $query->whereNull('community_user.joined_at')
                    ->orWhere('community_user.joined_at', '<=', $referenceMonth->copy()->endOfMonth());
            })
            ->count();

        $paidContributions = $community->contributions()
            ->where('reference_month', $referenceMonth)
            ->where('type', ContributionType::Monthly)
            ->whereNull('reversed_at')
            ->get();

        $totalPaid = $paidContributions->count();
        $totalCollected = $paidContributions->sum('amount');
        $totalDefaulting = max($totalMembers - $totalPaid, 0);

        $this->storeMemberTotals($community);

        return ContributionReport::updateOrCreate(
            ['community_id' => $community->id, 'reference_month' => $referenceMonth],
            [
                'total_members' => $totalMembers,
                'total_paid' => $totalPaid,
                'total_defaulting' => $totalDefaulting,
                'total_collected' => $totalCollected,
                'generated_at' => Carbon::now(),
            ],
        );
    }

    /**
     * Recalculate each member's lifetime contribution totals up to the current month.
     */
    private function storeMemberTotals(Community $community): void
    {
        $currentMonth = Carbon::now()->startOfMonth();

        $monthlyTotals = $community->contributions()
            ->where('type', ContributionType::Monthly)
            ->whereNull('reversed_at')
            ->where('reference_month', '<=', $currentMonth)
            ->selectRaw('user_id, SUM(amount) as total')
            ->groupBy('user_id')
            ->pluck('total', 'user_id');

        $donationTotals = $community->contributions()
            ->where('type', ContributionType::Donation)
            ->whereNull('reversed_at')
            ->where('reference_month', '<=', $currentMonth)
            ->selectRaw('user_id, SUM(amount) as total')
            ->groupBy('user_id')
            ->pluck('total', 'user_id');

        $community->members()
            ->get(['users.id'])
            ->each(function (User $member) use ($community, $monthlyTotals, $donationTotals): void {
                $community->members()->updateExistingPivot($member->id, [
                    'total_monthly' => round((float) ($monthlyTotals[$member->id] ?? 0), 2),
                    'total_donations' => round((float) ($donationTotals[$member->id] ?? 0), 2),
                ]);
            });
    }
}
