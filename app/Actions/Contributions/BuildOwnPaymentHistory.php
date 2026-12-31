<?php

namespace App\Actions\Contributions;

use App\Enums\ContributionType;
use App\Models\Community;
use App\Models\Contribution;
use App\Models\User;
use Illuminate\Support\Carbon;

class BuildOwnPaymentHistory
{
    /**
     * Build the monthly payment grid for a member in a community.
     *
     * @return array{
     *     months: array<int, array{reference_month: string, status: 'paid'|'pending', amount: string|null}>
     * }
     */
    public function handle(User $user, Community $community): array
    {
        $activeMonths = $community->contributions()
            ->where('user_id', $user->id)
            ->where('type', ContributionType::Monthly)
            ->whereNull('reversed_at')
            ->get(['reference_month', 'amount'])
            ->mapWithKeys(fn (Contribution $contribution): array => [
                $contribution->reference_month->format('Y-m') => (string) $contribution->amount,
            ]);

        $startMonth = $this->resolveStartMonth($user, $community);
        $currentMonth = Carbon::now()->startOfMonth();

        $months = [];
        $cursor = $currentMonth->copy();

        while ($cursor->greaterThanOrEqualTo($startMonth)) {
            $referenceMonth = $cursor->format('Y-m');
            $isPaid = $activeMonths->has($referenceMonth);

            $months[] = [
                'reference_month' => $referenceMonth,
                'status' => $isPaid ? 'paid' : 'pending',
                'amount' => $isPaid ? $activeMonths->get($referenceMonth) : null,
            ];

            $cursor->subMonth();
        }

        return [
            'months' => $months,
        ];
    }

    private function resolveStartMonth(User $user, Community $community): Carbon
    {
        $joinedAt = $user->communities()
            ->where('community_id', $community->id)
            ->first()
            ?->pivot
            ?->getAttribute('joined_at');

        if ($joinedAt !== null) {
            return Carbon::parse($joinedAt)->startOfMonth();
        }

        $firstContributionMonth = $community->contributions()
            ->where('user_id', $user->id)
            ->orderBy('reference_month')
            ->value('reference_month');

        if ($firstContributionMonth !== null) {
            return Carbon::parse($firstContributionMonth)->startOfMonth();
        }

        return Carbon::now()->startOfMonth();
    }
}
