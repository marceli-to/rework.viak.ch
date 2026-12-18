{{--
	What a POST stated for Google, written out on the page after its redirect
	([[Tracking]], [[19-conversion-tracking]]): `generate_lead`,
	`newsletter_signup`, `sign_up`. Taken from the session, so a reload pushes
	nothing twice. Pushed whatever the banner says, as `purchase` is: Consent
	Mode decides what Google may do with it, and the container's consent checks
	what Meta may.

	Plain JSON, `JSON_HEX_TAG` keeping a `</script>` in a course title
	harmless, as the layout's JSON-LD: readable in the page's source, where
	phase 1 checks it.

	`$events` lets a page add its own, stated as it renders: the course's and
	the software's `view_item`.
--}}
@props(['events' => []])
@php($events = [...\App\Support\Tracking::pull(), ...array_filter($events)])
@if ($events)
	<script>
		@foreach ($events as $event)
			@if (isset($event['ecommerce']))
				window.dataLayer.push({ ecommerce: null });
			@endif
			window.dataLayer.push({!! json_encode($event, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!});
		@endforeach
	</script>
@endif
