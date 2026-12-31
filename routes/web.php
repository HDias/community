<?php

use App\Http\Controllers\Api\BrasilApiController;
use App\Http\Controllers\Communities\AdministrationController;
use App\Http\Controllers\Communities\CommunityController;
use App\Http\Controllers\Communities\ContributionController;
use App\Http\Controllers\Communities\ContributionHistoryController;
use App\Http\Controllers\Communities\ContributionReportController;
use App\Http\Controllers\Communities\ContributionSettingController;
use App\Http\Controllers\Communities\MemberController;
use App\Http\Controllers\Communities\PositionController;
use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::resource('communities', CommunityController::class)->except(['show', 'create']);
    Route::post('communities/{community}/switch', [CommunityController::class, 'switchCommunity'])
        ->name('communities.switch');

    Route::resource('positions', PositionController::class)->except(['create', 'show', 'edit']);
    Route::resource('members', MemberController::class)->except(['show', 'destroy']);
    Route::resource('administrations', AdministrationController::class)->only(['index', 'store', 'show', 'update', 'destroy']);
    Route::post('administrations/{administration}/members', [AdministrationController::class, 'assignMember'])
        ->name('administrations.members.store');
    Route::get('administrations/{administration}/members/search', [AdministrationController::class, 'searchMembers'])
        ->name('administrations.members.search');
    Route::delete('administrations/{administration}/members/{user}', [AdministrationController::class, 'removeMember'])
        ->name('administrations.members.destroy');

    Route::get('contributions', [ContributionController::class, 'index'])
        ->name('contributions.index');
    Route::get('contributions/history', ContributionHistoryController::class)
        ->name('contributions.history');
    Route::get('contributions/settings', [ContributionSettingController::class, 'index'])
        ->name('contributions.settings.index');
    Route::post('contributions/settings', [ContributionSettingController::class, 'store'])
        ->name('contributions.settings.store');
    Route::put('contributions/settings/{contributionSetting}', [ContributionSettingController::class, 'update'])
        ->name('contributions.settings.update');
    Route::post('contributions', [ContributionController::class, 'store'])
        ->name('contributions.store');
    Route::get('contributions/donations', [ContributionController::class, 'indexDonations'])
        ->name('contributions.donations.index');
    Route::get('contributions/donations/create', [ContributionController::class, 'createDonation'])
        ->name('contributions.donations.create');
    Route::post('contributions/donations', [ContributionController::class, 'storeDonation'])
        ->name('contributions.donations.store');
    Route::post('contributions/{contribution}/reverse', [ContributionController::class, 'revert'])
        ->name('contributions.reverse');
    Route::get('contributions/report', [ContributionReportController::class, 'index'])
        ->name('contributions.report.index');

    Route::get('api/brasil/states', [BrasilApiController::class, 'states'])->name('api.brasil.states');
    Route::get('api/brasil/cities/{uf}', [BrasilApiController::class, 'cities'])->name('api.brasil.cities');
});

require __DIR__.'/settings.php';
