<?php

use App\Enums\CommunityRole;
use App\Enums\ContributionType;
use App\Models\Administration;
use App\Models\AdministrationMember;
use App\Models\Community;
use App\Models\Position;
use App\Models\Profile;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

function attachContributionIndexMember(Community $community, User $user): void
{
    attachContributionIndexMemberWithJoinedAt($community, $user, now());
}

function attachContributionIndexMemberWithJoinedAt(Community $community, User $user, ?CarbonInterface $joinedAt): void
{
    $community->members()->attach($user->id, [
        'role' => CommunityRole::Member->value,
        'joined_at' => $joinedAt,
    ]);
}

function attachContributionIndexExecutive(Community $community, User $user): void
{
    attachContributionIndexMember($community, $user);

    $administration = $community->currentAdministration ?? Administration::factory()->create([
        'community_id' => $community->id,
    ]);
    $community->update(['current_administration_id' => $administration->id]);

    $position = Position::factory()->create([
        'community_id' => $community->id,
        'has_admin_access' => true,
    ]);

    AdministrationMember::factory()->create([
        'administration_id' => $administration->id,
        'user_id' => $user->id,
        'position_id' => $position->id,
    ]);
}

function attachContributionIndexNonExecutive(Community $community, User $user): void
{
    attachContributionIndexMember($community, $user);

    $administration = $community->currentAdministration ?? Administration::factory()->create([
        'community_id' => $community->id,
    ]);
    $community->update(['current_administration_id' => $administration->id]);

    $position = Position::factory()->create([
        'community_id' => $community->id,
        'has_admin_access' => false,
    ]);

    AdministrationMember::factory()->create([
        'administration_id' => $administration->id,
        'user_id' => $user->id,
        'position_id' => $position->id,
    ]);
}

test('admin can view the contributions index', function () {
    $community = Community::factory()->create();
    $admin = User::factory()->create(['is_admin' => true]);

    $this->actingAs($admin)
        ->get(route('contributions.index', ['community' => $community->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('contributions/index')
            ->where('community.id', $community->id)
        );
});

test('executive can view the contributions index', function () {
    $community = Community::factory()->create();
    $executive = User::factory()->create(['is_admin' => false]);
    attachContributionIndexExecutive($community, $executive);

    $this->actingAs($executive)
        ->get(route('contributions.index', ['community' => $community->id]))
        ->assertOk();
});

test('non-executive position holder cannot view the contributions index', function () {
    $community = Community::factory()->create();
    $nonExecutive = User::factory()->create(['is_admin' => false]);
    attachContributionIndexNonExecutive($community, $nonExecutive);

    $this->actingAs($nonExecutive)
        ->get(route('contributions.index', ['community' => $community->id]))
        ->assertForbidden();
});

test('plain member cannot view the contributions index', function () {
    $community = Community::factory()->create();
    $plainMember = User::factory()->create(['is_admin' => false]);
    attachContributionIndexMember($community, $plainMember);

    $this->actingAs($plainMember)
        ->get(route('contributions.index', ['community' => $community->id]))
        ->assertForbidden();
});

test('cross-community executive cannot view another community contributions index', function () {
    $community = Community::factory()->create();
    $outsider = User::factory()->create(['is_admin' => false]);
    attachContributionIndexExecutive(Community::factory()->create(), $outsider);

    $this->actingAs($outsider)
        ->get(route('contributions.index', ['community' => $community->id]))
        ->assertForbidden();
});

test('a user managing a single community is redirected to its contributions index', function () {
    $community = Community::factory()->create();
    $admin = User::factory()->create(['is_admin' => true]);

    $this->actingAs($admin)
        ->get(route('contributions.index'))
        ->assertRedirect('/contributions?community='.$community->id);
});

test('a user managing multiple communities sees the community picker', function () {
    Community::factory()->count(2)->create();
    $admin = User::factory()->create(['is_admin' => true]);

    $this->actingAs($admin)
        ->get(route('contributions.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('contributions/index')
            ->where('community', null)
            ->has('communities', 2)
        );
});

test('members are marked as paid when they have a monthly contribution for the reference month', function () {
    $community = Community::factory()->create();
    $admin = User::factory()->create(['is_admin' => true]);

    $paidMember = User::factory()->create(['name' => 'Ana Silva']);
    $pendingMember = User::factory()->create(['name' => 'Bruno Costa']);
    attachContributionIndexMember($community, $paidMember);
    attachContributionIndexMember($community, $pendingMember);

    $referenceMonth = now()->startOfMonth();

    $community->contributions()->create([
        'user_id' => $paidMember->id,
        'reference_month' => $referenceMonth,
        'monthly_key' => $referenceMonth,
        'amount' => 50,
        'registered_by' => $admin->id,
        'type' => ContributionType::Monthly,
    ]);

    $this->actingAs($admin)
        ->get(route('contributions.index', ['community' => $community->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('members.data.0.name', 'Ana Silva')
            ->where('members.data.0.paid', true)
            ->where('members.data.1.name', 'Bruno Costa')
            ->where('members.data.1.paid', false)
        );
});

test('the month query parameter changes the reference month', function () {
    $community = Community::factory()->create();
    $admin = User::factory()->create(['is_admin' => true]);
    $member = User::factory()->create(['name' => 'Ana Silva']);

    $previousMonth = now()->startOfMonth()->subMonth();
    attachContributionIndexMemberWithJoinedAt($community, $member, $previousMonth->copy()->subMonth());

    $community->contributions()->create([
        'user_id' => $member->id,
        'reference_month' => $previousMonth,
        'monthly_key' => $previousMonth,
        'amount' => 50,
        'registered_by' => $admin->id,
        'type' => ContributionType::Monthly,
    ]);

    $this->actingAs($admin)
        ->get(route('contributions.index', [
            'community' => $community->id,
            'month' => $previousMonth->format('Y-m'),
        ]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('referenceMonth', $previousMonth->format('Y-m'))
            ->where('members.data.0.paid', true)
        );
});

test('a member who joined after the reference month is not listed', function () {
    $this->travelTo('2026-12-15 12:00:00');

    $community = Community::factory()->create();
    $admin = User::factory()->create(['is_admin' => true]);
    $octoberMember = User::factory()->create(['name' => 'Ana Silva']);
    $novemberMember = User::factory()->create(['name' => 'Bruno Costa']);

    attachContributionIndexMemberWithJoinedAt($community, $octoberMember, Carbon::parse('2026-10-15 10:00:00'));
    attachContributionIndexMemberWithJoinedAt($community, $novemberMember, Carbon::parse('2026-11-10 10:00:00'));

    $this->actingAs($admin)
        ->get(route('contributions.index', [
            'community' => $community->id,
            'month' => '2026-10',
        ]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('members.data', 1)
            ->where('members.data.0.name', 'Ana Silva')
        );
});

test('a member who joined mid-month appears in that month', function () {
    $this->travelTo('2026-12-15 12:00:00');

    $community = Community::factory()->create();
    $admin = User::factory()->create(['is_admin' => true]);
    $member = User::factory()->create(['name' => 'Ana Silva']);

    attachContributionIndexMemberWithJoinedAt($community, $member, Carbon::parse('2026-10-15 10:00:00'));

    $this->actingAs($admin)
        ->get(route('contributions.index', [
            'community' => $community->id,
            'month' => '2026-10',
        ]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('members.data', 1)
            ->where('members.data.0.name', 'Ana Silva')
            ->where('members.data.0.paid', false)
        );
});

test('a member who joined on the last day of the reference month appears in that month', function () {
    $this->travelTo('2026-12-15 12:00:00');

    $community = Community::factory()->create();
    $admin = User::factory()->create(['is_admin' => true]);
    $member = User::factory()->create(['name' => 'Ana Silva']);

    attachContributionIndexMemberWithJoinedAt($community, $member, Carbon::parse('2026-10-31 23:59:59'));

    $this->actingAs($admin)
        ->get(route('contributions.index', [
            'community' => $community->id,
            'month' => '2026-10',
        ]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('members.data', 1)
            ->where('members.data.0.name', 'Ana Silva')
        );
});

test('a member who joined in november appears in the november listing', function () {
    $this->travelTo('2026-12-15 12:00:00');

    $community = Community::factory()->create();
    $admin = User::factory()->create(['is_admin' => true]);
    $member = User::factory()->create(['name' => 'Ana Silva']);

    attachContributionIndexMemberWithJoinedAt($community, $member, Carbon::parse('2026-11-10 10:00:00'));

    $this->actingAs($admin)
        ->get(route('contributions.index', [
            'community' => $community->id,
            'month' => '2026-11',
        ]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('members.data', 1)
            ->where('members.data.0.name', 'Ana Silva')
        );
});

test('a member with null joined_at appears in any reference month', function () {
    $this->travelTo('2026-12-15 12:00:00');

    $community = Community::factory()->create();
    $admin = User::factory()->create(['is_admin' => true]);
    $member = User::factory()->create(['name' => 'Ana Silva']);

    attachContributionIndexMemberWithJoinedAt($community, $member, null);

    foreach (['2026-10', '2026-11'] as $month) {
        $this->actingAs($admin)
            ->get(route('contributions.index', [
                'community' => $community->id,
                'month' => $month,
            ]))
            ->assertInertia(fn (Assert $page) => $page
                ->has('members.data', 1)
                ->where('members.data.0.name', 'Ana Silva')
            );
    }
});

test('members from another community are not listed', function () {
    $this->travelTo('2026-12-15 12:00:00');

    $community = Community::factory()->create();
    $otherCommunity = Community::factory()->create();
    $admin = User::factory()->create(['is_admin' => true]);
    $member = User::factory()->create(['name' => 'Ana Silva']);
    $outsider = User::factory()->create(['name' => 'Outro Membro']);

    attachContributionIndexMemberWithJoinedAt($community, $member, Carbon::parse('2026-10-15 10:00:00'));
    attachContributionIndexMemberWithJoinedAt($otherCommunity, $outsider, Carbon::parse('2026-10-15 10:00:00'));

    $this->actingAs($admin)
        ->get(route('contributions.index', [
            'community' => $community->id,
            'month' => '2026-10',
        ]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('members.data', 1)
            ->where('members.data.0.name', 'Ana Silva')
        );
});

test('the effective monthly amount for the reference month is exposed', function () {
    $community = Community::factory()->create();
    $admin = User::factory()->create(['is_admin' => true]);

    $community->contributionSettings()->create([
        'monthly_amount' => 50,
        'effective_from' => now()->startOfMonth(),
    ]);

    $this->actingAs($admin)
        ->get(route('contributions.index', ['community' => $community->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('monthlyAmount', '50.00')
        );
});

test('members can be searched by name', function () {
    $community = Community::factory()->create();
    $admin = User::factory()->create(['is_admin' => true]);

    $ana = User::factory()->create(['name' => 'Ana Silva']);
    $bruno = User::factory()->create(['name' => 'Bruno Costa']);
    attachContributionIndexMember($community, $ana);
    attachContributionIndexMember($community, $bruno);

    $this->actingAs($admin)
        ->get(route('contributions.index', [
            'community' => $community->id,
            'search' => 'Bruno',
        ]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('members.data', 1)
            ->where('members.data.0.name', 'Bruno Costa')
            ->where('search', 'Bruno')
        );
});

test('members can be searched by cpf with or without formatting', function () {
    $community = Community::factory()->create();
    $admin = User::factory()->create(['is_admin' => true]);

    $ana = User::factory()->create(['name' => 'Ana Silva']);
    $bruno = User::factory()->create(['name' => 'Bruno Costa']);
    attachContributionIndexMember($community, $ana);
    attachContributionIndexMember($community, $bruno);

    Profile::factory()->create([
        'user_id' => $bruno->id,
        'cpf' => '52998224725',
    ]);

    $this->actingAs($admin)
        ->get(route('contributions.index', [
            'community' => $community->id,
            'search' => '529.982.247-25',
        ]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('members.data', 1)
            ->where('members.data.0.name', 'Bruno Costa')
            ->where('members.data.0.cpf', '52998224725')
        );
});

test('the member list is paginated', function () {
    $community = Community::factory()->create();
    $admin = User::factory()->create(['is_admin' => true]);

    User::factory()->count(55)->create()->each(
        fn (User $member) => attachContributionIndexMember($community, $member)
    );

    $this->actingAs($admin)
        ->get(route('contributions.index', ['community' => $community->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('members.data', 50)
            ->where('members.total', 55)
            ->where('members.per_page', 50)
            ->where('members.current_page', 1)
            ->where('members.last_page', 2)
        );

    $this->actingAs($admin)
        ->get(route('contributions.index', [
            'community' => $community->id,
            'page' => 2,
        ]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('members.data', 5)
            ->where('members.current_page', 2)
        );
});

test('a setting effective mid-month exposes the monthly amount for that month', function () {
    $this->travelTo(now()->startOfMonth()->addDays(19));

    $community = Community::factory()->create();
    $admin = User::factory()->create(['is_admin' => true]);

    $community->contributionSettings()->create([
        'monthly_amount' => 50,
        'effective_from' => now()->startOfMonth()->addDays(5),
    ]);

    $this->actingAs($admin)
        ->get(route('contributions.index', ['community' => $community->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('monthlyAmount', '50.00')
        );
});

test('a future setting leaves the monthly amount unconfigured', function () {
    $community = Community::factory()->create();
    $admin = User::factory()->create(['is_admin' => true]);

    $community->contributionSettings()->create([
        'monthly_amount' => 50,
        'effective_from' => now()->addDay(),
    ]);

    $this->actingAs($admin)
        ->get(route('contributions.index', ['community' => $community->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('monthlyAmount', null)
        );
});

test('a future setting does not override the active monthly amount', function () {
    $community = Community::factory()->create();
    $admin = User::factory()->create(['is_admin' => true]);

    $community->contributionSettings()->create([
        'monthly_amount' => 5,
        'effective_from' => now()->subMonth(),
    ]);
    $community->contributionSettings()->create([
        'monthly_amount' => 50,
        'effective_from' => now()->addDay(),
    ]);

    $this->actingAs($admin)
        ->get(route('contributions.index', ['community' => $community->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('monthlyAmount', '5.00')
        );
});
