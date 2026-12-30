<?php

use App\Http\Controllers\Api\AdminEtlController;
use App\Http\Controllers\Api\AnalysisController;
use App\Http\Controllers\Api\RegionProfileController;
use App\Http\Controllers\Api\SpatialLayerController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    // Public Read-Only Spatial Layers & Choropleth (RFC 7946 GeoJSON)
    Route::get('/layers/{domain}/choropleth', [SpatialLayerController::class, 'choropleth'])
        ->name('api.v1.layers.choropleth');
    Route::get('/layers/hazard-zones', [SpatialLayerController::class, 'hazardZones'])
        ->name('api.v1.layers.hazard-zones');

    // Public Read-Only Facilities, Region Profiles, Dashboard & Saved Views
    Route::get('/facilities/accessibility', [AnalysisController::class, 'facilityAccessibility'])
        ->name('api.v1.facilities.accessibility');
    Route::get('/facilities', [AdminEtlController::class, 'listFacilities'])
        ->name('api.v1.facilities.index');
    Route::get('/analysis/cross-overlay', [AnalysisController::class, 'crossOverlay'])
        ->name('api.v1.analysis.cross-overlay');
    Route::post('/analysis/simulate-facility', [AnalysisController::class, 'simulateFacility'])
        ->name('api.v1.analysis.simulate-facility');
    Route::get('/regions/nearest', [RegionProfileController::class, 'nearest'])
        ->name('api.v1.regions.nearest');
    Route::get('/regions/{kodeKemendagri}/profile', [RegionProfileController::class, 'profile'])
        ->name('api.v1.regions.profile');
    Route::get('/dashboard/summary', [AdminEtlController::class, 'dashboardSummary'])
        ->name('api.v1.dashboard.summary');
    Route::get('/saved-views', [AdminEtlController::class, 'listSavedViews'])
        ->name('api.v1.saved-views.index');
    Route::get('/export/{format}', [AdminEtlController::class, 'exportData'])
        ->name('api.v1.export');

    // Analis & Admin Protected Mutations (Session + RBAC Middleware)
    Route::middleware(['web', 'role:analis,admin'])->group(function (): void {
        Route::post('/analysis/agriculture/saw', [AnalysisController::class, 'recalculateAgricultureSaw'])
            ->name('api.v1.analysis.agri-saw');
        Route::post('/saved-views', [AdminEtlController::class, 'storeSavedView'])
            ->name('api.v1.saved-views.store');
    });

    // Admin-Only Protected Mutations (Facility Survey CRUD & ETL Sync)
    Route::middleware(['web', 'role:admin'])->group(function (): void {
        Route::post('/facilities', [AdminEtlController::class, 'storeFacility'])
            ->name('api.v1.facilities.store');
        Route::delete('/facilities/{facility}', [AdminEtlController::class, 'destroyFacility'])
            ->name('api.v1.facilities.destroy');
        Route::post('/admin/sync/{source}', [AdminEtlController::class, 'runSync'])
            ->name('api.v1.admin.sync');
    });
});
