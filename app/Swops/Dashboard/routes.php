<?php

declare(strict_types=1);

use App\Swops\Dashboard\DashboardController;
use App\Swops\Dashboard\ElisController;
use Illuminate\Support\Facades\Route;

/*
 * The Software Ops dashboard: a page beside the app's own dashboard, for admins only. Read-only but
 * for one route, the eLIS delivery a person approves.
 * Loaded from `SwopsServiceProvider`, so nothing in `routes/web.php` changes.
 */
Route::middleware(['web', 'auth', 'role:admin'])
	->prefix('software-ops')
	->name('swops.dashboard')
	->group(function (): void {
		Route::get('/', [DashboardController::class, 'index']);
		Route::get('/bestellung/{number}', [DashboardController::class, 'show'])
			->where('number', '[0-9]{5,6}')
			->name('.order');
		// the dashboard's one write: «Über eLIS liefern», the approval of an eLIS delivery
		Route::post('/bestellung/{number}/elis', [ElisController::class, 'store'])
			->where('number', '[0-9]{5,6}')
			->name('.elis');
	});
