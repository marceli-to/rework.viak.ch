<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Course;
use App\Models\ExpertProfile;
use App\Models\LicenceProduct;
use App\Models\News;
use App\Models\Page;
use App\Models\Project;
use App\Models\Software;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Throwable;

/**
 * Points the links inside the site's copy at where they lead now
 * ([[09-public-site]], *The audit after the switch*, 2026-12-16).
 *
 * Copy written on legacy links legacy's URLs: `/de/kurs/{slug}/{uuid}`, or
 * relatively, `../../de/kontakt`, which from a course page is `/de/de/…`. Both
 * still arrive, through a 301 or two, but every click and every crawl pays
 * for the hop, and a relative link breaks the moment a page moves.
 *
 * **The site itself decides where a link leads.** Each internal link is asked
 * of the app, as a request through its own HTTP kernel, and its redirects are
 * followed to the page that answers 200: the same routes and the same
 * legacy maps the live site uses, with nothing second-guessed here. A link
 * that lands is rewritten to that page's path; one that ends in a 404 is
 * reported and left as it is, for an editor. External links, anchors,
 * `mailto:` and links that already land without a hop are not touched.
 *
 * **Reports by default; `--write` saves.** Run it once without, read the
 * list, then with. Safe to rerun: a second run finds nothing to do.
 */
class RelinkContent extends Command
{
	protected $signature = 'content:relink {--write : Save the rewritten links; without it, only report}';

	protected $description = 'Rewrite links in the copy that reach their page through a redirect';

	/** The models with editor copy, and so with links. */
	private const MODELS = [
		Course::class,
		Software::class,
		Project::class,
		News::class,
		LicenceProduct::class,
		Page::class,
		ExpertProfile::class,
	];

	/** The status a link gets when it lands on the sign-in screen: left alone, not broken. */
	private const SIGN_IN = 401;

	/** @var array<string, array{0: ?string, 1: ?string}> href => [new href or null, broken path or null] */
	private array $resolved = [];

	/** @var array<int, array<int, string>> */
	private array $changes = [];

	/** @var array<int, array<int, string>> */
	private array $broken = [];

	public function handle(): int
	{
		// The command object outlives a run when it is called twice in one process.
		$this->resolved = $this->changes = $this->broken = [];
		$saved = 0;

		foreach (self::MODELS as $class) {
			$class::query()->orderBy('id')->each(function (Model $model) use (&$saved) {
				if ($this->relink($model) && $this->option('write')) {
					$model->save();
					$saved++;
				}
			});
		}

		if ($this->changes !== []) {
			$this->table(['Record', 'Field', 'Link', 'Becomes'], $this->changes);
		}

		if ($this->broken !== []) {
			$this->components->warn('These links end in a 404 and are left as they are, for an editor:');
			$this->table(['Record', 'Field', 'Link'], $this->broken);
		}

		$count = count($this->changes);

		match (true) {
			$count === 0 => $this->components->info('No link to rewrite.'),
			$this->option('write') => $this->components->info("{$count} links rewritten in {$saved} records."),
			default => $this->components->info("{$count} links would be rewritten. Run again with --write to save."),
		};

		return self::SUCCESS;
	}

	/** Rewrites the links in every text attribute of one record; true if any changed. */
	private function relink(Model $model): bool
	{
		$changed = false;
		$translatable = method_exists($model, 'getTranslatableAttributes') ? $model->getTranslatableAttributes() : [];

		foreach (array_keys($model->getAttributes()) as $attribute) {
			$label = class_basename($model).' '.($model->getAttribute('uuid') ?? $model->getKey());

			if (in_array($attribute, $translatable, true)) {
				$value = $model->getTranslations($attribute);
			} else {
				$value = $model->getAttribute($attribute);
			}

			if (! is_string($value) && ! is_array($value)) {
				continue;
			}

			$new = $this->walk($value, fn (string $html) => $this->rewrite($html, $label, $attribute));

			if ($new === $value) {
				continue;
			}

			in_array($attribute, $translatable, true)
				? $model->setTranslations($attribute, $new)
				: $model->setAttribute($attribute, $new);
			$changed = true;
		}

		return $changed;
	}

	/**
	 * @param  string|array<mixed>  $value
	 * @return string|array<mixed>
	 */
	private function walk(string|array $value, callable $rewrite): string|array
	{
		if (is_string($value)) {
			return str_contains($value, 'href') ? $rewrite($value) : $value;
		}

		return array_map(fn ($item) => is_string($item) || is_array($item) ? $this->walk($item, $rewrite) : $item, $value);
	}

	private function rewrite(string $html, string $record, string $field): string
	{
		return (string) preg_replace_callback(
			'/(<a\b[^>]*?\bhref\s*=\s*)(["\'])(.*?)\2/is',
			function (array $match) use ($record, $field) {
				$href = html_entity_decode($match[3], ENT_QUOTES | ENT_HTML5, 'UTF-8');
				[$new, $broken] = $this->resolved[$href] ??= $this->resolve($href);

				if ($broken !== null) {
					$this->broken[] = [$record, $field, $href];
				}

				if ($new === null) {
					return $match[0];
				}

				$this->changes[] = [$record, $field, $href, $new];

				return $match[1].$match[2].e($new).$match[2];
			},
			$html,
		);
	}

	/**
	 * Where an internal link lands: the new href if it should change, and the
	 * path if it ends in an error.
	 *
	 * @return array{0: ?string, 1: ?string}
	 */
	private function resolve(string $href): array
	{
		$relative = false;
		$host = config('site.canonical_host');

		if (preg_match('#^https?://([^/?\#]+)(.*)$#i', $href, $m)) {
			if (! $this->isOwn($m[1])) {
				return [null, null];
			}
			$host = mb_strtolower($m[1]);
			$path = $m[2] === '' ? '/' : $m[2];
		} elseif (str_starts_with($href, '/') && ! str_starts_with($href, '//')) {
			$path = $href;
		} elseif (preg_match('#^(?:\./|\.\./)*([a-z]{2}/.*|[a-z]{2})$#', $href, $m) && in_array(substr($m[1], 0, 2), config('site.locales'), true)) {
			// Relative to a page that is gone: legacy wrote its links from
			// the language root, and that is what they meant.
			$path = '/'.$m[1];
			$relative = true;
		} else {
			return [null, null];
		}

		[$path, $fragment] = array_pad(explode('#', $path, 2), 2, null);
		$fragment = $fragment !== null ? '#'.$fragment : '';

		// A file the web server hands out itself never reaches the app.
		if (is_file(public_path(ltrim((string) parse_url($path, PHP_URL_PATH), '/')))) {
			return [null, null];
		}

		[$status, $landed, $hops, $anchor] = $this->follow($host, $path);

		if ($status === self::SIGN_IN) {
			return [null, null];
		}

		if ($status !== 200) {
			return [null, $path];
		}

		// The link's own anchor, else the one the redirect points at: the
		// shop's map sends a product to its block, `…/rhinoceros#rhinoceros-9`.
		return $hops > 0 || $relative ? [$landed.($fragment ?: $anchor), null] : [null, null];
	}

	/**
	 * Asks the app for a path and follows its redirects, as a browser would.
	 * The host matters: a link to the old shop is answered by its redirect map.
	 *
	 * @return array{0: int, 1: string, 2: int, 3: string}
	 */
	private function follow(string $host, string $path): array
	{
		$kernel = app(HttpKernel::class);
		$hops = 0;
		$anchor = '';

		while (true) {
			$request = Request::create($path, 'GET', server: [
				'HTTP_HOST' => $host,
				'HTTPS' => 'on',
			]);

			try {
				$response = $kernel->handle($request);
				$kernel->terminate($request, $response);
			} catch (Throwable) {
				return [500, $path, $hops, $anchor];
			}

			$status = $response->getStatusCode();

			if (! $response->isRedirection() || $hops >= 5) {
				return [$status, $path, $hops, $anchor];
			}

			$location = parse_url((string) $response->headers->get('Location'));
			$next = ($location['path'] ?? '/').(isset($location['query']) ? '?'.$location['query'] : '');

			if (isset($location['host']) && ! $this->isOwn($location['host'])) {
				return [$status, $path, $hops, $anchor];
			}

			// Behind a sign-in: the link is to a page for customers, not a dead one.
			if (str_starts_with($next, '/login')) {
				return [self::SIGN_IN, $path, $hops, $anchor];
			}

			$anchor = isset($location['fragment']) ? '#'.$location['fragment'] : $anchor;

			$host = $location['host'] ?? $host;
			$path = $next;
			$hops++;
		}
	}

	/** This site's own hosts: the canonical one and the domains that redirect to it. */
	private function isOwn(string $host): bool
	{
		$host = mb_strtolower($host);

		return in_array($host, [
			config('site.canonical_host'),
			'www.'.config('site.canonical_host'),
			'viak.ch',
			'www.viak.ch',
			parse_url((string) config('app.url'), PHP_URL_HOST),
			...config('site.shop_hosts'),
		], true);
	}
}
