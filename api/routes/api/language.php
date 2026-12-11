<?php

// /api/v1/language routes — Master Translation Register (Translation PRD §10–§11, §14).
// Required from routes/api.php inside the authenticated group (auth:sanctum,
// session check, throttle, SetRlsContext, idempotency) — never register these
// routes outside that group. Behind the LANGUAGE_SERVICES_ENABLED feature flag.

use App\Http\Controllers\Api\V1\Language\LanguageSettingsController;
use App\Http\Controllers\Api\V1\Language\TermController;
use App\Http\Controllers\Api\V1\Language\TermImportController;
use App\Http\Controllers\Api\V1\Language\TermReleaseController;
use App\Http\Middleware\EnsureLanguageServicesEnabled;
use Illuminate\Support\Facades\Route;

Route::prefix('language')->middleware(EnsureLanguageServicesEnabled::class)->group(function () {
    Route::get('terms', [TermController::class, 'index']);
    Route::get('domains', [TermController::class, 'domains']);
    Route::get('concepts/{concept}', [TermController::class, 'concept'])->whereNumber('concept');
    Route::post('term-proposals', [TermController::class, 'propose']);
    Route::get('review-queue', [TermController::class, 'reviewQueue']);
    Route::post('variants/{variant}/submit', [TermController::class, 'submit'])->whereNumber('variant');
    Route::post('variants/{variant}/decision', [TermController::class, 'decide'])->whereNumber('variant');

    Route::get('imports', [TermImportController::class, 'index']);
    Route::post('imports/preview', [TermImportController::class, 'preview']);
    Route::get('imports/{import}', [TermImportController::class, 'show'])->whereNumber('import');
    Route::get('imports/{import}/errors', [TermImportController::class, 'errors'])->whereNumber('import');
    Route::post('imports/{import}/rehearse', [TermImportController::class, 'rehearse'])->whereNumber('import');
    Route::post('imports/{import}/commit', [TermImportController::class, 'commit'])->whereNumber('import');

    Route::get('releases', [TermReleaseController::class, 'index']);
    Route::post('releases', [TermReleaseController::class, 'store']);
    Route::get('releases/{release}', [TermReleaseController::class, 'show'])->whereNumber('release');
    Route::get('releases/{release}/export', [TermReleaseController::class, 'export'])->whereNumber('release');

    // Editable settings: policy versions and the named-reviewer register.
    Route::prefix('settings')->group(function () {
        Route::get('policy', [LanguageSettingsController::class, 'current']);
        Route::get('policies', [LanguageSettingsController::class, 'policies']);
        Route::post('policies', [LanguageSettingsController::class, 'storePolicy']);
        Route::put('policies/{policy}', [LanguageSettingsController::class, 'updatePolicy'])->whereNumber('policy');
        Route::post('policies/{policy}/approve', [LanguageSettingsController::class, 'approvePolicy'])->whereNumber('policy');
        Route::post('policies/{policy}/discard', [LanguageSettingsController::class, 'discardPolicy'])->whereNumber('policy');

        Route::get('candidates', [LanguageSettingsController::class, 'candidates']);
        Route::get('assignments', [LanguageSettingsController::class, 'assignments']);
        Route::post('assignments', [LanguageSettingsController::class, 'storeAssignment']);
        Route::post('assignments/{assignment}/decision', [LanguageSettingsController::class, 'decideAssignment'])->whereNumber('assignment');
        Route::post('assignments/{assignment}/revoke', [LanguageSettingsController::class, 'revokeAssignment'])->whereNumber('assignment');
    });
});
