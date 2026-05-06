<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\MovieController;
use App\Http\Controllers\PaymentController;
use Illuminate\Support\Facades\Route;

// Public endpoints
Route::post('/login', [AuthController::class, 'login']);
Route::post('/register', [AuthController::class, 'register']);
Route::get('/movies', [MovieController::class, 'index']);
Route::get('/movies/recommend', [MovieController::class, 'getRecommendations']);
Route::get('/movies/{id}/recommendations', [MovieController::class, 'recommendationsByMovie'])->whereNumber('id');
Route::get('/movies/{id}/tfidf', [MovieController::class, 'tfidfByMovie'])->whereNumber('id');
Route::get('/movies/{id}/similarities', [MovieController::class, 'similaritiesByMovie'])->whereNumber('id');
Route::get('/movies/{id}', [MovieController::class, 'show'])->whereNumber('id');
Route::get('/recommendations/item-to-item', [MovieController::class, 'itemToItemRecommendations']);
Route::post('/recommendations/user-profile', [MovieController::class, 'userProfileRecommendations']);

// Protected endpoints
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', [AuthController::class, 'user']);
    Route::get('/movies/dashboard-recommendations', [MovieController::class, 'getDashboardRecommendations']);
    Route::apiResource('bookings', BookingController::class)->only(['index', 'store', 'show']);
    Route::apiResource('payments', PaymentController::class)->only(['index', 'store', 'show']);
});
