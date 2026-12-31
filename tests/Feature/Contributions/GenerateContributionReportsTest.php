<?php

use App\Actions\Contributions\GenerateContributionReports;
use App\Enums\CommunityRole;
use App\Enums\ContributionType;
use App\Jobs\GenerateCommunityContributionReport;
use App\Models\Community;
use App\Models\Contribution;
use App\Models\ContributionReport;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;

test('the console command dispatches one job per community that has members', function () {
    Bus::fake();

    $communityWithMembers = Community::factory()->create();
    $communityWithMembers->members()->attach(User::factory()->create()->id, [
        'role' => CommunityRole::Member->value,
        'joined_at' => now(),
    ]);

    Community::factory()->create();

    $this->artisan('contributions:generate-reports')->assertSuccessful();

    Bus::assertDispatchedTimes(GenerateCommunityContributionReport::class, 1);
    Bus::assertDispatched(fn (GenerateCommunityContributionReport $job): bool => $job->community->is($communityWithMembers));
});

test('the console command targets the previous month on the last day of a month', function () {
    $this->travelTo('2026-12-31 09:00:00');
    Bus::fake();

    $community = Community::factory()->create();
    $community->members()->attach(User::factory()->create()->id, [
        'role' => CommunityRole::Member->value,
        'joined_at' => now(),
    ]);

    $this->artisan('contributions:generate-reports')->assertSuccessful();

    Bus::assertDispatched(fn (GenerateCommunityContributionReport $job): bool => $job->referenceMonth->toDateString() === '2026-11-01');
});

test('the job creates a report with correct totals', function () {
    $community = Community::factory()->create();
    $registrar = User::factory()->create();

    $paidMember = User::factory()->create();
    $defaultingMember = User::factory()->create();

    foreach ([$paidMember, $defaultingMember] as $member) {
        $community->members()->attach($member->id, [
            'role' => CommunityRole::Member->value,
            'joined_at' => now()->subMonths(2),
        ]);
    }

    $referenceMonth = now()->startOfMonth();

    Contribution::factory()->create([
        'community_id' => $community->id,
        'user_id' => $paidMember->id,
        'registered_by' => $registrar->id,
        'reference_month' => $referenceMonth,
        'monthly_key' => $referenceMonth,
        'amount' => 50,
        'type' => ContributionType::Monthly,
    ]);

    (new GenerateCommunityContributionReport($community, $referenceMonth))->handle(app(GenerateContributionReports::class));

    $report = ContributionReport::where('community_id', $community->id)
        ->where('reference_month', $referenceMonth)
        ->first();

    expect($report)->not->toBeNull()
        ->and($report->total_members)->toBe(2)
        ->and($report->total_paid)->toBe(1)
        ->and($report->total_defaulting)->toBe(1)
        ->and((float) $report->total_collected)->toBe(50.0);
});

test('members who joined after the reference month are excluded from report totals', function () {
    $community = Community::factory()->create();
    $referenceMonth = Carbon::parse('2026-10-01');

    $joinedMember = User::factory()->create();
    $futureMember = User::factory()->create();

    $community->members()->attach($joinedMember->id, [
        'role' => CommunityRole::Member->value,
        'joined_at' => Carbon::parse('2026-10-15 10:00:00'),
    ]);
    $community->members()->attach($futureMember->id, [
        'role' => CommunityRole::Member->value,
        'joined_at' => Carbon::parse('2026-11-01 00:00:00'),
    ]);

    (new GenerateCommunityContributionReport($community, $referenceMonth))->handle(app(GenerateContributionReports::class));

    $report = ContributionReport::where('community_id', $community->id)
        ->where('reference_month', $referenceMonth)
        ->first();

    expect($report)->not->toBeNull()
        ->and($report->total_members)->toBe(1)
        ->and($report->total_defaulting)->toBe(1);
});

test('members who joined on the last day of the reference month count in report totals', function () {
    $community = Community::factory()->create();
    $referenceMonth = Carbon::parse('2026-10-01');

    $member = User::factory()->create();

    $community->members()->attach($member->id, [
        'role' => CommunityRole::Member->value,
        'joined_at' => Carbon::parse('2026-10-31 23:59:59'),
    ]);

    (new GenerateCommunityContributionReport($community, $referenceMonth))->handle(app(GenerateContributionReports::class));

    $report = ContributionReport::where('community_id', $community->id)
        ->where('reference_month', $referenceMonth)
        ->first();

    expect($report)->not->toBeNull()
        ->and($report->total_members)->toBe(1)
        ->and($report->total_defaulting)->toBe(1);
});

test('members with null joined_at count in report totals', function () {
    $community = Community::factory()->create();
    $referenceMonth = Carbon::parse('2026-10-01');

    $member = User::factory()->create();

    $community->members()->attach($member->id, [
        'role' => CommunityRole::Member->value,
        'joined_at' => null,
    ]);

    (new GenerateCommunityContributionReport($community, $referenceMonth))->handle(app(GenerateContributionReports::class));

    $report = ContributionReport::where('community_id', $community->id)
        ->where('reference_month', $referenceMonth)
        ->first();

    expect($report)->not->toBeNull()
        ->and($report->total_members)->toBe(1)
        ->and($report->total_defaulting)->toBe(1);
});

test('running the job twice for the same community and month updates the existing report', function () {
    $community = Community::factory()->create();
    $referenceMonth = now()->startOfMonth();

    $job = new GenerateCommunityContributionReport($community, $referenceMonth);
    $action = app(GenerateContributionReports::class);

    $job->handle($action);
    $job->handle($action);

    expect(ContributionReport::where('community_id', $community->id)->count())->toBe(1);
});

test('the job stores lifetime monthly and donation totals on each member pivot up to the current month', function () {
    $this->travelTo('2026-12-15 12:00:00');

    $community = Community::factory()->create();
    $otherCommunity = Community::factory()->create();
    $registrar = User::factory()->create();

    $member = User::factory()->create();
    $otherMember = User::factory()->create();

    foreach ([$member, $otherMember] as $communityMember) {
        $community->members()->attach($communityMember->id, [
            'role' => CommunityRole::Member->value,
            'joined_at' => now()->subYear(),
        ]);
    }

    $currentMonth = now()->startOfMonth();
    $referenceMonth = $currentMonth->copy()->subMonth();

    $createContribution = function (Community $targetCommunity, array $attributes) use ($registrar) {
        return Contribution::factory()->create([
            'community_id' => $targetCommunity->id,
            'registered_by' => $registrar->id,
            ...$attributes,
        ]);
    };

    $createContribution($community, [
        'user_id' => $member->id,
        'reference_month' => $currentMonth->copy()->subMonths(2),
        'monthly_key' => $currentMonth->copy()->subMonths(2),
        'amount' => 50,
        'type' => ContributionType::Monthly,
    ]);
    $createContribution($community, [
        'user_id' => $member->id,
        'reference_month' => $referenceMonth,
        'monthly_key' => $referenceMonth,
        'amount' => 60,
        'type' => ContributionType::Monthly,
    ]);
    $createContribution($community, [
        'user_id' => $member->id,
        'reference_month' => $currentMonth,
        'monthly_key' => $currentMonth,
        'amount' => 70,
        'type' => ContributionType::Monthly,
    ]);
    $createContribution($community, [
        'user_id' => $member->id,
        'reference_month' => $currentMonth->copy()->addMonth(),
        'monthly_key' => $currentMonth->copy()->addMonth(),
        'amount' => 80,
        'type' => ContributionType::Monthly,
    ]);

    $reversedMonthly = $createContribution($community, [
        'user_id' => $member->id,
        'reference_month' => $referenceMonth,
        'monthly_key' => null,
        'amount' => 30,
        'type' => ContributionType::Monthly,
    ]);
    $reversedMonthly->forceFill([
        'reversed_at' => now(),
        'reversed_by' => $registrar->id,
        'reversal_reason' => 'Mistake.',
    ])->save();

    $createContribution($community, [
        'user_id' => $member->id,
        'reference_month' => $currentMonth,
        'monthly_key' => null,
        'amount' => 25,
        'type' => ContributionType::Donation,
    ]);

    $reversedDonation = $createContribution($community, [
        'user_id' => $member->id,
        'reference_month' => $currentMonth,
        'monthly_key' => null,
        'amount' => 10,
        'type' => ContributionType::Donation,
    ]);
    $reversedDonation->forceFill([
        'reversed_at' => now(),
        'reversed_by' => $registrar->id,
        'reversal_reason' => 'Mistake.',
    ])->save();

    $createContribution($community, [
        'user_id' => null,
        'reference_month' => $currentMonth,
        'monthly_key' => null,
        'amount' => 500,
        'type' => ContributionType::Donation,
    ]);

    $createContribution($otherCommunity, [
        'user_id' => $member->id,
        'reference_month' => $currentMonth,
        'monthly_key' => $currentMonth,
        'amount' => 999,
        'type' => ContributionType::Monthly,
    ]);

    $createContribution($community, [
        'user_id' => $otherMember->id,
        'reference_month' => $currentMonth,
        'monthly_key' => $currentMonth,
        'amount' => 40,
        'type' => ContributionType::Monthly,
    ]);
    $createContribution($community, [
        'user_id' => $otherMember->id,
        'reference_month' => $currentMonth->copy()->addMonth(),
        'monthly_key' => $currentMonth->copy()->addMonth(),
        'amount' => 90,
        'type' => ContributionType::Monthly,
    ]);

    $job = new GenerateCommunityContributionReport($community, $referenceMonth);
    $action = app(GenerateContributionReports::class);
    $job->handle($action);
    $job->handle($action);

    $memberPivot = $community->members()->where('users.id', $member->id)->first()->pivot;
    $otherMemberPivot = $community->members()->where('users.id', $otherMember->id)->first()->pivot;

    expect((float) $memberPivot->total_monthly)->toBe(180.0)
        ->and((float) $memberPivot->total_donations)->toBe(25.0)
        ->and((float) $otherMemberPivot->total_monthly)->toBe(40.0)
        ->and((float) $otherMemberPivot->total_donations)->toBe(0.0);
});
