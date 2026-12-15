<?php

declare(strict_types=1);

namespace App\Swops\Dashboard;

use App\Swops\Orders\Orders;
use App\Swops\Orders\OrderView;

/**
 * The orders the dashboard shows, read through `Orders::readOnly()`: a page load never creates a
 * swops row (a missing one is an unsaved default), and the app-order → swops-row mapping stays in
 * one place, `Orders`. Frozen orders stay in: on a screen they are the ones a person has to look
 * at. No Python counterpart.
 */
final class Board
{
	private readonly Orders $orders;

	public function __construct()
	{
		$this->orders = Orders::readOnly();
	}

	/**
	 * Every managed order that is not cancelled, open or delivered, newest number first; none
	 * without a cutoff (`swops.managed_since`).
	 *
	 * @return list<OrderView>
	 */
	public function orders(): array
	{
		return $this->orders->managed();
	}

	/** One managed order by its five- or six-digit number, cancelled ones included. */
	public function find(string $number): ?OrderView
	{
		return $this->orders->find($number);
	}
}
