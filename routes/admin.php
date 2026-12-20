<?php

use App\Http\Controllers\Admin\AdminAiCallingNumbersController;
use App\Http\Controllers\Admin\AdminAiCallingSettingsController;
use App\Http\Controllers\Admin\AgencyController;
use App\Http\Controllers\Admin\AgencyResourceController;
use App\Http\Controllers\Admin\CloudflareHostnameController;
use App\Http\Controllers\Admin\ContentController;
use App\Http\Controllers\Admin\CreditController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\FailedJobController;
use App\Http\Controllers\Admin\GenerationController;
use App\Http\Controllers\Admin\ImpersonationController;
use App\Http\Controllers\Admin\PlanController;
use App\Http\Controllers\Admin\ProviderHealthController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\SubscriptionController;
use App\Http\Controllers\Admin\SystemController;
use App\Http\Controllers\Admin\TourReportController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\WorkspaceController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

/*
 * Admin console for platform administrators (users.is_admin).
 * Grant access with: php artisan admin:grant you@example.com
 */
Route::middleware(['auth', 'verified', 'can:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');

    Route::get('users', [UserController::class, 'index'])->name('users.index');
    Route::post('users', [UserController::class, 'store'])->name('users.store');
    Route::patch('users/{user}', [UserController::class, 'update'])->name('users.update');
    Route::patch('users/{user}/suspension', [UserController::class, 'suspension'])->name('users.suspension');
    Route::delete('users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
    Route::post('users/{user}/impersonate', [ImpersonationController::class, 'start'])->middleware('throttle:20,1')->name('users.impersonate');

    Route::get('workspaces', [WorkspaceController::class, 'index'])->name('workspaces.index');
    Route::get('workspaces/{workspace}', [WorkspaceController::class, 'show'])->name('workspaces.show');
    Route::post('workspaces/{workspace}/subscription', [SubscriptionController::class, 'store'])->name('workspaces.subscription.store');
    Route::delete('workspaces/{workspace}/subscription', [SubscriptionController::class, 'destroy'])->name('workspaces.subscription.destroy');
    Route::post('workspaces/{workspace}/credits', [CreditController::class, 'store'])->middleware('throttle:30,1')->name('workspaces.credits.store');

    // Keys and prices: the password is asked again before this page opens.
    Route::middleware(RequirePassword::class)->group(function () {
        Route::get('settings', [SettingsController::class, 'index'])->name('settings.index');
        Route::post('settings/test-email', [SettingsController::class, 'testEmail'])->middleware('throttle:5,1')->name('settings.test-email');
        Route::put('settings/{group}', [SettingsController::class, 'update'])->name('settings.update');
        Route::delete('settings/{group}', [SettingsController::class, 'destroy'])->name('settings.destroy');
        Route::post('settings/{group}/test', [SettingsController::class, 'test'])->middleware('throttle:20,1')->name('settings.test');
    });

    Route::get('ai-calling', [AdminAiCallingSettingsController::class, 'index'])->name('ai-calling.settings');
    Route::put('ai-calling', [AdminAiCallingSettingsController::class, 'update'])->name('ai-calling.settings.update');
    Route::put('ai-calling/workspaces/{workspace}', [AdminAiCallingSettingsController::class, 'updateWorkspace'])->name('ai-calling.workspaces.update');
    Route::put('ai-calling/numbers/shared', [AdminAiCallingNumbersController::class, 'toggle'])->name('ai-calling.numbers.shared');
    Route::get('ai-calling/numbers/search', [AdminAiCallingNumbersController::class, 'search'])->name('ai-calling.numbers.search');
    Route::post('ai-calling/numbers/connect', [AdminAiCallingNumbersController::class, 'connect'])->name('ai-calling.numbers.connect');
    Route::post('ai-calling/numbers/buy', [AdminAiCallingNumbersController::class, 'buy'])->name('ai-calling.numbers.buy');
    Route::post('ai-calling/numbers/{number}/retry', [AdminAiCallingNumbersController::class, 'retry'])->whereNumber('number')->name('ai-calling.numbers.retry');
    Route::patch('ai-calling/numbers/{number}/daily-limit', [AdminAiCallingNumbersController::class, 'dailyLimit'])->whereNumber('number')->name('ai-calling.numbers.daily-limit');
    Route::delete('ai-calling/numbers/{number}', [AdminAiCallingNumbersController::class, 'destroy'])->whereNumber('number')->name('ai-calling.numbers.destroy');

    Route::resource('plans', PlanController::class)->only(['index', 'store', 'update', 'destroy']);

    Route::get('cloudflare-hostnames', [CloudflareHostnameController::class, 'index'])->name('cloudflare-hostnames.index');
    Route::delete('cloudflare-hostnames/{hostnameId}', [CloudflareHostnameController::class, 'destroy'])->name('cloudflare-hostnames.destroy');

    Route::get('agencies', AgencyController::class)->name('agencies');
    Route::resource('resources', AgencyResourceController::class)->only(['index', 'store', 'update', 'destroy']);

    Route::get('content', [ContentController::class, 'index'])->name('content.index');
    Route::get('reports', [TourReportController::class, 'index'])->name('reports.index');
    Route::patch('reports/{report}', [TourReportController::class, 'update'])->name('reports.update');
    Route::get('generations', [GenerationController::class, 'index'])->name('generations.index');
    Route::get('credits', [CreditController::class, 'index'])->name('credits.index');

    Route::get('jobs', [FailedJobController::class, 'index'])->name('jobs.index');
    Route::post('jobs/{uuid}/retry', [FailedJobController::class, 'retry'])->name('jobs.retry');
    Route::delete('jobs/{uuid}', [FailedJobController::class, 'destroy'])->name('jobs.destroy');
    Route::delete('jobs', [FailedJobController::class, 'flush'])->name('jobs.flush');

    Route::get('provider-health', [ProviderHealthController::class, 'index'])->name('provider-health.index');
    Route::post('provider-health/check/{provider?}', [ProviderHealthController::class, 'check'])->middleware('throttle:10,1')->name('provider-health.check');
    Route::post('provider-health/{provider}/resolve', [ProviderHealthController::class, 'resolve'])->name('provider-health.resolve');

    Route::get('system', SystemController::class)->name('system');
});

// Returning from "sign in as" must work while signed in as the other user.
Route::middleware(['auth'])->post('impersonation/stop', [ImpersonationController::class, 'stop'])->name('impersonation.stop');
