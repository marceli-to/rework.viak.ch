<?php

declare(strict_types=1);

use App\Swops\Dashboard\DashboardController;
use Illuminate\Support\Facades\Route;

/*
 * The Software Ops dashboard: a read-only page beside the app's own dashboard, for admins only.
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
	});
