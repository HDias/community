<?php

use App\Actions\Contributions\BuildOwnPaymentHistory;
use App\Enums\CommunityRole;
use App\Enums\ContributionType;
use App\Models\Community;
use App\Models\Contribution;
use App\Models\User;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

function createOwnHistoryMember(Community $community, array $pivot = []): User
{
    $member = User::factory()->create(['is_admin' => false]);

    $community->members()->attach($member->id, [
        'role' => CommunityRole::Member->value,
        'joined_at' => Carbon::parse('2026-04-10 12:00:00'),
        ...$pivot,
    ]);

    return $member;
}

function createOwnHistoryContribution(
    Community $community,
    User $member,
    User $registrar,
    string $referenceMonth,
    array $attributes = [],
): Contribution {
    $month = Carbon::parse($referenceMonth)->startOfMonth();

    return $community->contributions()->create([
        'user_id' => $member->id,
        'reference_month' => $month,
        'monthly_key' => $month,
        'amount' => 50,
        'registered_by' => $registrar->id,
        'type' => ContributionType::Monthly,
        ...$attributes,
    ]);
}

test('it builds the monthly payment grid since the member joined', function () {
    $this->travelTo('2026-06-15 12:00:00');

    $community = Community::factory()->create();
    $member = createOwnHistoryMember($community);
    $registrar = User::factory()->create(['is_admin' => true]);

    createOwnHistoryContribution($community, $member, $registrar, '2026-04');
    createOwnHistoryContribution($community, $member, $registrar, '2026-06');

    $history = app(BuildOwnPaymentHistory::class)->handle($member, $community);

    expect($history['months'])->toHaveCount(3)
        ->and($history['months'][0])->toBe([
            'reference_month' => '2026-06',
            'status' => 'paid',
            'amount' => '50.00',
        ])
        ->and($history['months'][1])->toBe([
            'reference_month' => '2026-05',
            'status' => 'pending',
            'amount' => null,
        ])
        ->and($history['months'][2])->toBe([
            'reference_month' => '2026-04',
            'status' => 'paid',
            'amount' => '50.00',
        ]);
});

test('guests are redirected to the login page', function () {
    $this->get(route('contributions.history'))->assertRedirect(route('login'));
});

test('a member can view their own contribution history page', function () {
    $this->travelTo('2026-06-15 12:00:00');

    $community = Community::factory()->create();
    $member = createOwnHistoryMember($community);
    $member->switchCommunity($community);

    $this->actingAs($member)
        ->get(route('contributions.history'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('contributions/history')
            ->where('community.id', $community->id)
            ->has('months', 3)
            ->where('months.0.reference_month', '2026-06')
            ->where('months.0.status', 'pending')
            ->where('months.0.amount', null)
        );
});

test('a reversed monthly payment is reported as pending', function () {
    $this->travelTo('2026-06-15 12:00:00');

    $community = Community::factory()->create();
    $member = createOwnHistoryMember($community);
    $registrar = User::factory()->create(['is_admin' => true]);

    $reversed = createOwnHistoryContribution($community, $member, $registrar, '2026-05');
    $reversed->forceFill([
        'reversed_at' => now(),
        'reversed_by' => $registrar->id,
        'reversal_reason' => 'Mistake.',
        'monthly_key' => null,
    ])->save();

    $history = app(BuildOwnPaymentHistory::class)->handle($member, $community);

    expect($history['months'][1])->toBe([
        'reference_month' => '2026-05',
        'status' => 'pending',
        'amount' => null,
    ]);
});

test('a member without a current community is redirected to the dashboard', function () {
    $member = User::factory()->create(['is_admin' => false]);

    $this->actingAs($member)
        ->get(route('contributions.history'))
        ->assertRedirect(route('dashboard'));
});

test('donations do not mark a month as paid', function () {
    $this->travelTo('2026-06-15 12:00:00');

    $community = Community::factory()->create();
    $member = createOwnHistoryMember($community, ['joined_at' => '2026-06-10 12:00:00']);
    $registrar = User::factory()->create(['is_admin' => true]);

    createOwnHistoryContribution($community, $member, $registrar, '2026-06', [
        'monthly_key' => null,
        'amount' => 100,
        'type' => ContributionType::Donation,
        'donor_type' => 'member',
    ]);

    $history = app(BuildOwnPaymentHistory::class)->handle($member, $community);

    expect($history['months'])->toBe([
        [
            'reference_month' => '2026-06',
            'status' => 'pending',
            'amount' => null,
        ],
    ]);
});

test('the history only considers the member payments in the current community', function () {
    $this->travelTo('2026-06-15 12:00:00');

    $community = Community::factory()->create();
    $otherCommunity = Community::factory()->create();
    $member = createOwnHistoryMember($community, ['joined_at' => '2026-05-10 12:00:00']);
    $otherCommunity->members()->attach($member->id, [
        'role' => CommunityRole::Member->value,
        'joined_at' => Carbon::parse('2026-05-10 12:00:00'),
    ]);
    $registrar = User::factory()->create(['is_admin' => true]);
    $otherMember = User::factory()->create(['is_admin' => false]);
    $community->members()->attach($otherMember->id, [
        'role' => CommunityRole::Member->value,
        'joined_at' => Carbon::parse('2026-05-10 12:00:00'),
    ]);

    createOwnHistoryContribution($community, $otherMember, $registrar, '2026-06', ['amount' => 99]);
    createOwnHistoryContribution($otherCommunity, $member, $registrar, '2026-06', ['amount' => 999]);

    $history = app(BuildOwnPaymentHistory::class)->handle($member, $community);

    expect($history['months'])->toBe([
        [
            'reference_month' => '2026-06',
            'status' => 'pending',
            'amount' => null,
        ],
        [
            'reference_month' => '2026-05',
            'status' => 'pending',
            'amount' => null,
        ],
    ]);
});

test('it falls back to the first contribution when joined_at is null', function () {
    $this->travelTo('2026-06-15 12:00:00');

    $community = Community::factory()->create();
    $member = createOwnHistoryMember($community, ['joined_at' => null]);
    $registrar = User::factory()->create(['is_admin' => true]);

    createOwnHistoryContribution($community, $member, $registrar, '2026-04');

    $history = app(BuildOwnPaymentHistory::class)->handle($member, $community);

    expect($history['months'])->toHaveCount(3)
        ->and($history['months'][0]['reference_month'])->toBe('2026-06')
        ->and($history['months'][1]['reference_month'])->toBe('2026-05')
        ->and($history['months'][2])->toBe([
            'reference_month' => '2026-04',
            'status' => 'paid',
            'amount' => '50.00',
        ]);
});

test('it falls back to the current month when joined_at is null and there are no contributions', function () {
    $this->travelTo('2026-06-15 12:00:00');

    $community = Community::factory()->create();
    $member = createOwnHistoryMember($community, ['joined_at' => null]);

    $history = app(BuildOwnPaymentHistory::class)->handle($member, $community);

    expect($history['months'])->toBe([
        [
            'reference_month' => '2026-06',
            'status' => 'pending',
            'amount' => null,
        ],
    ]);
});
