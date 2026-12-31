<?php

namespace App\Http\Controllers\Communities;

use App\Actions\Contributions\BuildOwnPaymentHistory;
use App\Http\Controllers\Controller;
use App\Models\Contribution;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ContributionHistoryController extends Controller
{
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

        return Inertia::render('contributions/history', [
            'community' => $community->only('id', 'name', 'slug'),
            'months' => $history['months'],
        ]);
    }
}
