@props(['item'])

@php
	$ends = \App\Support\RentalRenewals::endsOn($item);
	$ended = $ends->isPast();
@endphp

{{--
	One rental in the profile's *Mietlizenzen* (Oliver, 2026-12-03;
	[[RentalRenewals::running]]): the order row's frame and its 4 / 3 / 5
	(`row/order`). The licence, the order it came on, then the end of its year
	and *Verlängern*, which opens the licence on its page, as the reminder
	mail's button does. One that has ended says so, until it drops off
	30 days later. The date carries a `*` to the list's footnote
	(`customer/profile`): the true end depends on when the manufacturer
	delivered (Oliver, 2026-12-08).
--}}
<article class="relative mt-16 border-t border-black pt-8 leading-[1.5] sm:mt-32 sm:pt-16 sm:text-lg sm:leading-[1.4] lg:text-xl">
	<div class="sm:grid sm:grid-cols-12 sm:gap-16 lg:gap-40">
		<div class="sm:col-span-4">
			<strong class="font-bold">{{ $item->description() }}</strong>
		</div>

		<div class="sm:col-span-3">
			Bestellung {{ $item->order->number }}<br>
			{{ $item->order->created_at->format('d.m.Y') }}
		</div>

		<div class="flex justify-between gap-16 max-sm:mt-16 sm:col-span-5">
			<div>
				<div>Gültig bis {{ $ends->format('d.m.Y') }}*</div>
				@if ($ended)
					<div class="mt-4 flex flex-wrap items-start gap-8">
						<x-ui.badge variant="warning">Abgelaufen</x-ui.badge>
					</div>
				@endif
			</div>

			<div>
				<x-ui.button href="{{ \App\Support\RentalRenewals::renewUrl($item) }}">Verlängern</x-ui.button>
			</div>
		</div>
	</div>
</article>
