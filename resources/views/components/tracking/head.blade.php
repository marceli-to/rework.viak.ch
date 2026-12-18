{{--
	Consent first, then Google Tag Manager ([[11-tracking]], step 1).

	Legacy's `web/partials/footer.blade.php`, moved into `<head>` where Google
	asks for it, and with two of chunk 11's findings fixed:

	- **Consent Mode v2**: all four signals default to `denied`. Legacy set
	  only `ad_storage` and `analytics_storage`; since March 2024 Google needs
	  `ad_user_data` and `ad_personalization` too for visitors from Switzerland
	  and the EU (finding 4). The banner grants them per category
	  (`site/components/cookie-consent.js`), including the marketing one
	  legacy never offered (finding 2).
	- **The container id is config** (`GTM_ID`), not written into the page.

	`dataLayer` and `gtag` always exist, so the banner can report a choice on
	a laptop too. The container itself loads **in production only**, as on
	legacy, and only with an id: a prototype never counts as VIAK's traffic.

	**A saved choice is restored here, before anything is pushed**
	([[19-conversion-tracking]]). The banner's script is a module and runs
	after the page's own inline pushes, so a returning visitor's `purchase`,
	or any event of [[Tracking]], used to reach the container while every
	signal still read `denied`: Google's tags sent it cookieless, and a Meta
	tag that requires `ad_storage` did not fire at all. The cookie is the
	banner's own (`viak_cookie_consent`, `cookie-consent.js`), read as it
	writes it; an expired one counts as none, as the banner then asks again.
	The banner still sends its update on every load: same values, no harm.
--}}
<script>
	window.dataLayer = window.dataLayer || [];
	function gtag(){dataLayer.push(arguments);}
	gtag('consent', 'default', {
		ad_storage: 'denied',
		ad_user_data: 'denied',
		ad_personalization: 'denied',
		analytics_storage: 'denied',
		wait_for_update: 500,
	});
	(function () {
		try {
			var saved = document.cookie.match(/(?:^|;\s*)viak_cookie_consent=([^;]*)/);
			if (!saved) return;
			var choice = JSON.parse(decodeURIComponent(saved[1]));
			if (choice.expirationTime && choice.expirationTime < Date.now()) return;
			var categories = Array.isArray(choice.categories) ? choice.categories : [];
			var state = function (category) { return categories.indexOf(category) > -1 ? 'granted' : 'denied'; };
			gtag('consent', 'update', {
				analytics_storage: state('analytics'),
				ad_storage: state('marketing'),
				ad_user_data: state('marketing'),
				ad_personalization: state('marketing'),
			});
		} catch (e) {
			// A cookie that does not parse is no choice: the banner asks again.
		}
	})();
</script>
@if (app()->isProduction() && ($gtm = config('services.gtm.id')))
	<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer',@js($gtm));</script>
@endif
