<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Home;
use App\Support\TrustedBrowsers;
use App\Support\TwoFactor;
use App\Support\TwoFactorSetupLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Fortify;

/**
 * For an admin whose role rests: the page that says so, and the setup behind
 * the mailed link ([[TwoFactorSetupLink]], [[21-security]], *Two-factor for
 * admins*).
 *
 * The setup in the dashboard ([[TwoFactorController]]) is for an admin whose
 * rights still hold; this one is for an admin who cannot reach the dashboard
 * any more. **Its POST takes no signature**, the form would have to carry it:
 * opening the signed link marks the session instead, for this account, and
 * the POST asks for that mark.
 */
class TwoFactorSetupController extends Controller
{
	private const SESSION = 'two_factor.setup';

	/** *Deine Admin-Rechte ruhen*; mails the link on the way in. */
	public function required(Request $request): View|RedirectResponse
	{
		$user = $request->user();

		if (! $user->adminRightsRest()) {
			return redirect(Home::for($user));
		}

		return view('site.auth.two-factor-required', [
			'email' => $user->email,
			'sent' => TwoFactorSetupLink::send($user),
		]);
	}

	/** *Link erneut senden*. */
	public function resend(Request $request): RedirectResponse
	{
		$user = $request->user();

		if (! $user->adminRightsRest()) {
			return redirect(Home::for($user));
		}

		return redirect()->route('two-factor.required')
			->with('status', TwoFactorSetupLink::send($user)
				? 'Wir haben Dir den Link noch einmal geschickt.'
				: 'Der Link ist eben erst unterwegs. Warte zwei Minuten, bevor Du ihn noch einmal anforderst.');
	}

	/**
	 * The mailed link: a **new secret** the first time it is opened in this
	 * session, so no secret anyone set up before, finished or not, is the one
	 * that counts; the same one on a reload, so a scanned code stays good.
	 */
	public function show(Request $request, EnableTwoFactorAuthentication $enable): View|RedirectResponse
	{
		$user = $this->linked($request);

		if ($user->hasTwoFactor()) {
			return redirect(Home::for($user));
		}

		if ($request->session()->get(self::SESSION) !== $user->getKey()) {
			$enable($user, force: true);
			$request->session()->put(self::SESSION, $user->getKey());
		}

		return view('site.auth.two-factor-setup', [
			'qrCode' => $user->twoFactorQrCodeSvg(),
			'secret' => Fortify::currentEncrypter()->decrypt($user->two_factor_secret),
		]);
	}

	/** The first code: confirms the secret, trusts this browser, shows the recovery codes once. */
	public function store(Request $request): Response|RedirectResponse
	{
		$user = $request->user();

		abort_unless(
			$request->session()->get(self::SESSION) === $user->getKey(),
			403,
			'Öffne den Link aus der Mail noch einmal.',
		);

		$request->validate(['code' => ['required', 'string', 'max:20']], [], ['code' => 'Code']);

		if (! TwoFactor::verify($user, $request->string('code')->value())) {
			return back()->withErrors(['code' => 'Dieser Code gilt nicht. Gib den aktuellen Code aus Deiner App ein.']);
		}

		$user->forceFill(['two_factor_confirmed_at' => now()])->save();
		TwoFactorAuthenticationConfirmed::dispatch($user);

		$request->session()->forget(self::SESSION);

		return response()->view('site.auth.two-factor-codes', [
			'codes' => $user->recoveryCodes(),
			'next' => Home::for($user),
		])->withCookie(TrustedBrowsers::trust($request, $user));
	}

	/** The signed-in account, which has to be the one the link names. */
	private function linked(Request $request): User
	{
		$user = $request->user();

		abort_unless(
			hash_equals((string) $user->uuid, (string) $request->query('account')),
			403,
			'Dieser Link gehört zu einem anderen Konto. Melde Dich mit dem Konto an, an das die Mail ging.',
		);

		return $user;
	}
}
