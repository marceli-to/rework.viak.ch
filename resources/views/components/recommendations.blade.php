@props(['courses', 'software', 'slider' => false])

{{--
	*Das könnte dich auch interessieren* ([[Recommendations]]): the courses
	and software VIAK picks, in *Beliebte Angebote*'s cards
	(`landing/_featured`), each tagged *Kurs* or *Software*, **without their
	pictures** (`plain`, Marcel 2026-10-20). Used under a software's page, a
	course's page and in the basket.

	**A slider under a page** (`slider`, Oliver in Roxy, 2026-12-02: "wenn 4
	angewählt sind … werden hier nur 3 angezeigt. da braucht es einen
	slider/punkte unten"): the testimonials' Swiper and dots
	([[testimonial.slider]]), as many in view as the grid had (two on a
	phone, three from sm), not paging by itself. With no more than fit, the
	dots hide. The basket keeps the grid: its six are fetched into the page.
--}}
@if ($slider)
	<div {{ $attributes }} x-data="testimonialSlider({ views: [2, 3, 3], autoplay: false })">
		<div class="swiper" x-ref="track">
			<div class="swiper-wrapper">
				{{-- `h-auto!` over Swiper's `height: 100%`, so each card
				     stretches to the tallest. --}}
				@foreach ($courses as $course)
					<div class="swiper-slide h-auto!">
						<x-card.course :course="$course" kind="Kurs" plain class="h-full" />
					</div>
				@endforeach

				@foreach ($software as $item)
					<div class="swiper-slide h-auto!">
						<x-card.software :software="$item" kind="Software" plain class="h-full" />
					</div>
				@endforeach
			</div>
		</div>

		<div x-ref="dots" class="mt-16 flex justify-center gap-8 lg:mt-24 [&>button]:size-10 [&>button]:cursor-pointer [&>button]:rounded-full [&>button]:bg-gray-400 [&>button]:transition-colors [&>button.is-active]:bg-teal"></div>
	</div>
@else
	<div {{ $attributes->class(['grid grid-cols-12 gap-16 lg:gap-40']) }}>
		@foreach ($courses as $course)
			<x-card.course :course="$course" kind="Kurs" plain class="col-span-6 sm:col-span-4" />
		@endforeach

		@foreach ($software as $item)
			<x-card.software :software="$item" kind="Software" plain class="col-span-6 sm:col-span-4" />
		@endforeach
	</div>
@endif
