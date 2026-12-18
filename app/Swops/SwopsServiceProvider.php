<?php

declare(strict_types=1);

namespace App\Swops;

use App\Events\LicenceOrderPlaced;
use App\Models\Invoice;
use App\Models\LicenceOrderItem;
use App\Swops\Console\ElisStock;
use App\Swops\Console\FetchMail;
use App\Swops\Console\ImportArticles;
use App\Swops\Console\ProcessInbox;
use App\Swops\Console\QueueDailyCheck;
use App\Swops\Console\Report;
use App\Swops\Elis\Elis;
use App\Swops\Elis\ElisClient;
use App\Swops\Elis\FakeElisClient;
use App\Swops\Elis\HttpElisClient;
use App\Swops\Intake\InvoiceObserver;
use App\Swops\Intake\LicenceOrderItemObserver;
use App\Swops\Intake\RecordFreeOrderPayment;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Laravel\Telescope\EntryType;
use Laravel\Telescope\IncomingEntry;
use Laravel\Telescope\Telescope;

/**
 * Wires Software Ops (`swops`) into the app: merges `config/swops.php`, registers the commands (`swops:report` included),
 * the two observers and the listener, the dashboard's routes and views (`swops::`), and adds the schedule. The observers and the listener are
 * always registered and check `swops.enabled` when they run; the schedule is added only when
 * Software Ops is enabled at the moment the schedule is resolved, and its commands run in the
 * background. No Python counterpart; the reference harness has no application container.
 */
final class SwopsServiceProvider extends ServiceProvider
{
	public function register(): void
	{
		$this->mergeConfigFrom(config_path('swops.php'), 'swops');
		// eLIS hands out real licences: the fake is the default, the real client the exception (`Elis::real()`)
		$this->app->singleton(ElisClient::class, fn (): ElisClient => Elis::real()
			? new HttpElisClient((string) config('swops.elis.url'), (string) config('swops.elis.key'), (string) config('swops.elis.group'))
			: new FakeElisClient);
		$this->commands([ElisStock::class, FetchMail::class, ImportArticles::class, ProcessInbox::class, QueueDailyCheck::class, Report::class]);
	}

	/** False for a recorded request to eLIS (`Telescope::filter`): its answer holds licence keys, and a 401 the API key. */
	public static function telescopeKeeps(IncomingEntry $entry): bool
	{
		return ! ($entry->type === EntryType::CLIENT_REQUEST && str_contains((string) ($entry->content['uri'] ?? ''), 'elisapi.mcneel.com'));
	}

	public function boot(): void
	{
		Invoice::observe(InvoiceObserver::class);
		LicenceOrderItem::observe(LicenceOrderItemObserver::class);
		Event::listen(LicenceOrderPlaced::class, RecordFreeOrderPayment::class);
		// the dashboard is read-only, so it is there whether or not Software Ops is enabled
		$this->loadRoutesFrom(__DIR__.'/Dashboard/routes.php');
		$this->loadViewsFrom(__DIR__.'/Dashboard/views', 'swops');
		$this->loadViewsFrom(__DIR__.'/Elis/views', 'swops-elis');

		// Telescope (development machines only) stores outgoing requests with their headers and answers:
		// for eLIS that would be the API key and the licence keys, so those requests are not recorded
		if (class_exists(Telescope::class)) {
			Telescope::hideRequestHeaders(['elis-api-key']);
			Telescope::filter(self::telescopeKeeps(...));
		}

		$this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
			if (! config('swops.enabled')) {
				return;
			}
			// in the background, so a slow Software Ops run never holds up the app's other scheduled tasks
			$schedule->command('swops:process')->everyMinute()->withoutOverlapping(10)->runInBackground();
			$schedule->command('swops:daily')->dailyAt('08:00')->runInBackground();
			$schedule->command('swops:fetch-mail')->everyFiveMinutes()->withoutOverlapping(10)->runInBackground();
			if (Elis::on()) {
				$schedule->command('swops:elis-stock')->dailyAt('08:10')->runInBackground();
			}
		});
	}
}
