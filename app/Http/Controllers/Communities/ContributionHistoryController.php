<?php

namespace App\Http\Controllers\Communities;

use App\Actions\Contributions\BuildOwnPaymentHistory;
use App\Http\Controllers\Controller;
use App\Models\Contribution;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ContributionHistoryController extends Controller
{
    private const MONTHS_PER_PAGE = 20;

    /**
     * Display the authenticated member's own monthly payment history.
     */
    public function __invoke(Request $request, BuildOwnPaymentHistory $buildOwnPaymentHistory): Response|RedirectResponse
    {
        $user = $request->user();
        $community = $user->currentCommunity;

        if (! $community) {
            return redirect()->route('dashboard');
        }

        Gate::authorize('viewOwnHistory', [Contribution::class, $user, $community]);

        $history = $buildOwnPaymentHistory->handle($user, $community);
        $page = LengthAwarePaginator::resolveCurrentPage();

        $months = new LengthAwarePaginator(
            array_slice($history['months'], ($page - 1) * self::MONTHS_PER_PAGE, self::MONTHS_PER_PAGE),
            count($history['months']),
            self::MONTHS_PER_PAGE,
            $page,
            ['path' => $request->url()],
        );
        $months->withQueryString();

        $membership = $user->communities()
            ->where('community_id', $community->id)
            ->first();

        $totalMonthly = (float) ($membership?->pivot?->getAttribute('total_monthly') ?? 0);
        $totalDonations = (float) ($membership?->pivot?->getAttribute('total_donations') ?? 0);

        return Inertia::render('contributions/history', [
            'community' => $community->only('id', 'name', 'slug'),
            'months' => $months,
            'totalMonthly' => number_format($totalMonthly, 2, '.', ''),
            'totalDonations' => number_format($totalDonations, 2, '.', ''),
            'totalContributed' => number_format($totalMonthly + $totalDonations, 2, '.', ''),
        ]);
    }
}
