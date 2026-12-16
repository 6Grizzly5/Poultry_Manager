<?php

use App\Http\Controllers\Api\{ActivityController, AlertController, AuthController, CampaignController, DashboardController, ExpenseController, FarmController, FinanceController, FlockController, HealthController, DailyMetricController, MemberController, MlController, MortalityController, NotificationController, ProductController, ProductionController, ProductionUnitController, ReportController, RevenueController, StockMovementController, WeightController};
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API PoultryManager — préfixe /api
| Succès : {data} (liste paginée : {data, links, meta}) · Erreurs : {message, errors?}
| Rôles : agent < manager < admin (contrôlés côté serveur, dans les contrôleurs et middlewares).
|--------------------------------------------------------------------------
*/
Route::get('/health', HealthController::class);

// --- Authentification (anciennes routes /login et /logout conservées) ---
Route::middleware('throttle:10,1')->group(function () {
    Route::post('/auth/register', [AuthController::class, 'register']);
    Route::post('/auth/login', [AuthController::class, 'login']);
    Route::post('/login', [AuthController::class, 'login']);
});

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::put('/auth/me', [AuthController::class, 'update']);
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::post('/notifications/read', [NotificationController::class, 'readAll']);

    // Exploitations de l'utilisateur (hors contexte "ferme active")
    Route::apiResource('farms', FarmController::class);

    // --- Tout ce qui suit travaille sur l'exploitation active (en-tête X-Exploitation-Id, sinon la première) ---
    Route::middleware('farm')->group(function () {
        Route::get('/dashboard', DashboardController::class);

        Route::apiResource('production-units', ProductionUnitController::class);
        Route::apiResource('production-cycles', CampaignController::class);
        Route::apiResource('flocks', FlockController::class);
        Route::apiResource('weights', WeightController::class);
        Route::apiResource('mortalities', MortalityController::class);
        Route::apiResource('productions', ProductionController::class);
        Route::apiResource('activities', ActivityController::class);
        Route::apiResource('daily-metrics', DailyMetricController::class);

        Route::apiResource('products', ProductController::class);
        Route::get('/stocks', [ProductController::class, 'index']);
        Route::apiResource('stock-movements', StockMovementController::class)->only(['index', 'show', 'store']);

        Route::apiResource('expenses', ExpenseController::class);
        Route::apiResource('revenues', RevenueController::class);
        Route::get('/finance/summary', [FinanceController::class, 'summary']);

        // Analyse intelligente (ML)
        Route::post('/ml/mortality/predict', [MlController::class, 'predict']);
        Route::get('/ml/predictions', [MlController::class, 'index']);
        Route::get('/ml/predictions/{id}', [MlController::class, 'show']);
        Route::get('/ml/model/status', [MlController::class, 'status']);
        Route::get('/ml/summary', [MlController::class, 'summary']);

        Route::get('/alerts', [AlertController::class, 'index']);
        Route::post('/alerts/{id}/resolve', [AlertController::class, 'resolve']);

        Route::get('/members', [MemberController::class, 'index']);
        Route::middleware('role:admin')->group(function () {
            Route::post('/members', [MemberController::class, 'store']);
            Route::put('/members/{user}', [MemberController::class, 'update']);
            Route::delete('/members/{user}', [MemberController::class, 'destroy']);
        });

        Route::middleware('role:manager')->group(function () {
            Route::post('/reports/monthly', [ReportController::class, 'request']);
            Route::get('/reports/monthly', [ReportController::class, 'show']);
        });
    });
});
