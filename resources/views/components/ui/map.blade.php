@props(['apiKey' => config('services.google_maps.key')])

{{--
	`web/components/content/map.blade.php` — the Google map on the Kontakt page,
	carried across as legacy has it: the Maps JavaScript API, legacy's grey
	styles and the black VA mark as the pin, at 16:10 (`ratio-container--16:10`).

	**It renders only with a key.** `GOOGLEMAPS_APIKEY` is the client's, and a
	Maps key is normally restricted to the live referrer — so locally and in
	tests this is the grey box at the map's size, which keeps the layout true
	without loading a script that would only draw Google's error.

	**Google is asked for it on a click, not on page view** (Christoph,
	2026-12-18, `19-conversion-tracking.md` *The banner and the
	Datenschutzerklärung*). Legacy loads the script with the page and asks
	nothing, and so did this until then: every visit to Kontakt went to
	Google, whatever the cookie banner had been told. The box now holds *Karte
	laden* and a line saying whose map it is; the click removes both and adds
	the script. Nothing is remembered: the next visit asks again, so no
	category in the banner and no cookie are needed for it.
--}}
<div class="relative aspect-[16/10] w-full bg-gray-200" id="js-map">
	@if ($apiKey)
		<div id="js-map-consent" class="absolute inset-0 flex flex-col items-center justify-center gap-8 p-16 text-center">
			<button type="button" onclick="loadMap()" class="flex items-center gap-4 leading-none hover:text-black sm:gap-8">
				<x-icon.arrow-right class="shrink-0" />
				<span>Karte laden</span>
			</button>
			<span class="text-md font-normal text-gray-600">Die Karte kommt von Google Maps. Beim Laden werden Daten an Google übertragen.</span>
		</div>
	@endif
</div>

@if ($apiKey)
	<script>
		function loadMap() {
			document.getElementById('js-map-consent').remove();

			var script = document.createElement('script');
			script.src = 'https://maps.googleapis.com/maps/api/js?key=' + encodeURIComponent(@js($apiKey)) + '&callback=initMap&v=weekly';
			script.async = true;
			document.head.appendChild(script);
		}

		function initMap() {

			var styles = [
					{
					"elementType": "geometry",
					"stylers": [
						{
							"color": "#f5f5f5"
						}
					]
				},
				{
					"elementType": "labels.icon",
					"stylers": [
						{
							"visibility": "off"
						}
					]
				},
				{
					"elementType": "labels.text.fill",
					"stylers": [
						{
							"color": "#000000"
						}
					]
				},
				{
					"elementType": "labels.text.stroke",
					"stylers": [
						{
							"color": "#f5f5f5"
						}
					]
				},
				{
					"featureType": "administrative.land_parcel",
					"elementType": "labels.text.fill",
					"stylers": [
						{
							"color": "#bdbdbd"
						}
					]
				},
				{
					"featureType": "poi",
					"elementType": "geometry",
					"stylers": [
						{
							"color": "#eeeeee"
						}
					]
				},
				{
					"featureType": "poi",
					"elementType": "labels.text.fill",
					"stylers": [
						{
							"color": "#757575"
						}
					]
				},
				{
					"featureType": "poi.park",
					"elementType": "geometry",
					"stylers": [
						{
							"color": "#e5e5e5"
						}
					]
				},
				{
					"featureType": "poi.park",
					"elementType": "labels.text.fill",
					"stylers": [
						{
							"color": "#9e9e9e"
						}
					]
				},
				{
					"featureType": "road",
					"elementType": "geometry",
					"stylers": [
						{
							"color": "#ffffff"
						}
					]
				},
				{
					"featureType": "road.arterial",
					"elementType": "labels.text.fill",
					"stylers": [
						{
							"color": "#757575"
						}
					]
				},
				{
					"featureType": "road.highway",
					"elementType": "geometry",
					"stylers": [
						{
							"color": "#dadada"
						}
					]
				},
				{
					"featureType": "road.highway",
					"elementType": "labels.text.fill",
					"stylers": [
						{
							"color": "#000000"
						}
					]
				},
				{
					"featureType": "road.local",
					"elementType": "labels.text.fill",
					"stylers": [
						{
							"color": "#9e9e9e"
						}
					]
				},
				{
					"featureType": "transit.line",
					"elementType": "geometry",
					"stylers": [
						{
							"color": "#e5e5e5"
						}
					]
				},
				{
					"featureType": "transit.station",
					"elementType": "geometry",
					"stylers": [
						{
							"color": "#eeeeee"
						}
					]
				},
				{
					"featureType": "water",
					"elementType": "geometry",
					"stylers": [
						{
							"color": "#c9c9c9"
						}
					]
				},
				{
					"featureType": "water",
					"elementType": "labels.text.fill",
					"stylers": [
						{
							"color": "#9e9e9e"
						}
					]
				}
			];

			const latLng = { lat: 47.38904320283179, lng: 8.524579610686503 };

			const map = new google.maps.Map(document.getElementById("js-map"), {
				zoom: 14,
				center: latLng,
			});
			map.setOptions({styles: styles});

			const marker = new google.maps.Marker({
				position: latLng,
				map: map,
				icon: {
					anchor: new google.maps.Point(0,0),
					url: 'data:image/svg+xml;utf-8, \
					<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 54" fill="none"><rect x="0.886154" y="46.7674" width="60" height="10" rx="2" transform="rotate(-50 0.886154 46.7674)" fill="black"/><rect x="8.54659" y="0.804733" width="60" height="10" rx="2" transform="rotate(50 8.54659 0.804733)" fill="black"/></svg>',
					scaledSize: new google.maps.Size(30, 34)
				}
			});
		}

		window.initMap = initMap;
	</script>
@endif
