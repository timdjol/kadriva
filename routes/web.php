<?php

use App\Http\Controllers\SiteController;
use App\Http\Controllers\VerifyEmailController;
use App\Http\Controllers\VideoFileController;
use App\Http\Middleware\PrivateSite;
use Illuminate\Support\Facades\Route;

Route::get('/robots.txt', [SiteController::class, 'robots']);
Route::get('/sitemap.xml', [SiteController::class, 'sitemap']);

Route::get('/verify-email/{id}/{hash}', VerifyEmailController::class)->middleware('throttle:20,1')->name('verification.verify');

// Every page of the SPA is listed here. Anything else gets the same shell with status 404 (see bootstrap/app.php).
Route::middleware(PrivateSite::class)->group(function (): void {
    Route::get('/', [SiteController::class, 'home']);
    Route::get('/catalog', [SiteController::class, 'catalog']);
    Route::get('/titles/{id}', [SiteController::class, 'titleById'])->where('id', '\d{1,18}');
    Route::get('/{section}/{slugId}', [SiteController::class, 'title'])->whereIn('section', ['movies', 'series']);
});
Route::get('/media/{source}', VideoFileController::class)->whereNumber('source');
Route::get('/privacy', [SiteController::class, 'privacy']);
Route::get('/search', [SiteController::class, 'hidden']);
Route::get('/favorites', [SiteController::class, 'hidden']);
Route::get('/account', [SiteController::class, 'hidden']);
Route::get('/reset-password/{token}', [SiteController::class, 'hidden'])->name('password.reset');
