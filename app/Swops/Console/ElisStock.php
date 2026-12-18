<?php

declare(strict_types=1);

namespace App\Swops\Console;

use App\Swops\Elis\ElisError;
use App\Swops\Elis\Stock;
use Illuminate\Console\Command;

/**
 * `swops:elis-stock`: reads the stock of the eLIS warehouse, stores it and sends the low-stock
 * warning when one is due ([[Stock]]). Daily at 08:10 from the schedule while the eLIS path is on;
 * the stock is also read before every delivery. Read-only towards eLIS. No Python counterpart.
 */
final class ElisStock extends Command
{
	protected $signature = 'swops:elis-stock';

	protected $description = 'Read the stock of the eLIS warehouse and warn when it runs low';

	public function handle(Stock $stock): int
	{
		try {
			$counts = $stock->refresh();
		} catch (ElisError $e) {
			// only the code: eLIS's answer to a wrong key repeats the key
			$this->error("eLIS nicht erreichbar ({$e->error})");

			return self::FAILURE;
		}
		ksort($counts);
		foreach ($counts as $product => $valid) {
			$this->line("{$product}: {$valid}");
		}
		foreach ($stock->low() as $product => $valid) {
			$this->warn("Lager knapp: {$product} {$valid}");
		}

		return self::SUCCESS;
	}
}
