<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasMedia;
use App\Models\Concerns\HasTestimonials;
use App\Models\Concerns\HasUuid;
use App\Models\Concerns\IsTaxonomy;
use App\Support\Search\IndexedForSearch;
use App\Support\SiteUrl;
use App\Support\Slug;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Spatie\Translatable\HasTranslations;

/**
 * A software, Rhinoceros, V-Ray, Maxwell…: what a course teaches, and since
 * chunk 05 what licence products are sold under ([[05-licences]]). The UI's
 * three levels are Software → Produkt → Lizenz.
 *
 * Since 2026-10-08 it has a page, drawn as a course page is: the same copy
 * columns by the same names, images, categories and SEO. The page lists its
 * products with their licences, and its courses.
 */
class Software extends Model
{
	use HasMedia;
	use HasTestimonials;
	use HasTranslations;
	use HasUuid;
	use IndexedForSearch;
	use IsTaxonomy;
	use SoftDeletes;

	protected $table = 'software';

	protected $fillable = [
		'slug', 'title', 'subtitle', 'short_description', 'full_description',
		'audiences', 'intro', 'courses_intro', 'licences_intro', 'quote',
		'licences_title', 'licences_subtitle', 'licences_lead', 'requirements', 'licences_quote',
		'licences_seo_title', 'licences_seo_description',
		'about_title', 'about_subtitle',
		'information', 'licence_note', 'seo_title', 'seo_description', 'seo_tags',
		'order', 'publish', 'featured', 'plugin', 'logo',
	];

	public $translatable = [
		'slug', 'title', 'subtitle', 'short_description', 'full_description',
		'audiences', 'intro', 'courses_intro', 'licences_intro', 'quote',
		'licences_title', 'licences_subtitle', 'licences_lead', 'requirements', 'licences_quote',
		'licences_seo_title', 'licences_seo_description',
		'about_title', 'about_subtitle',
		'information', 'licence_note', 'seo_title', 'seo_description', 'seo_tags',
	];

	protected function casts(): array
	{
		return ['publish' => 'boolean', 'featured' => 'boolean', 'plugin' => 'boolean'];
	}

	/**
	 * The slug is made from the title once, whichever door creates it (this
	 * form, the settings list, the `+` beside the product form's select, the
	 * import), and not again: a renamed software keeps its URL.
	 */
	protected static function booted(): void
	{
		static::creating(function (Software $software): void {
			if (blank($software->getTranslation('slug', 'de', false))) {
				$software->setTranslations('slug', self::freeSlug((string) $software->getTranslation('title', 'de', false)));
			}
		});
	}

	/**
	 * **Läuft in**: the programs a plugin Angebot runs in (#72, the client
	 * 2026-11-12). Optional: Bongo runs in Rhinoceros, V-Ray in too many to
	 * name. Its products are listed under *Plugins* on each of them.
	 */
	public function hosts(): BelongsToMany
	{
		return $this->belongsToMany(Software::class, 'software_host', 'software_id', 'host_id');
	}

	/** The plugin Angebote that run in it, the other side of [[Software::hosts]]. */
	public function plugins(): BelongsToMany
	{
		return $this->belongsToMany(Software::class, 'software_host', 'host_id', 'software_id');
	}

	/**
	 * **Its licence page** (#71) exists while it sells something: published
	 * with a listed product under it ([[LicenceController::show]]).
	 */
	public function scopeSellsLicences(Builder $query): Builder
	{
		return $query->published()->whereHas('products', fn (Builder $products) => $products->listed());
	}

	/** The products an order may name it as host of ([[LicenceProduct::hosts]]). */
	public function hostOf(): BelongsToMany
	{
		return $this->belongsToMany(LicenceProduct::class, 'licence_product_host');
	}

	/** The licence products sold under it. */
	public function products(): HasMany
	{
		// Each loaded product knows its software: its URL needs the slug ([[SiteUrl::licence]]).
		return $this->hasMany(LicenceProduct::class)->chaperone();
	}

	/**
	 * The Vorhaben it is picked for, in their order: the chips on the Angebot
	 * page ([[14-angebote]]). The other side of [[Project::software]], which
	 * is where it is edited.
	 */
	public function projects(): BelongsToMany
	{
		return $this->belongsToMany(Project::class, 'project_software')->published()->ordered();
	}

	/**
	 * *Kurs ab CHF …* on the Angebot tile ([[14-angebote]]): the lowest fee of
	 * a Veranstaltung that can be booked, of a published course for this
	 * software. Null, *Kurs auf Anfrage*, when there is none. A free one
	 * (`free_of_charge`, a 0 fee) does not count: *ab CHF 0* would be wrong.
	 *
	 * The homepage's tile falls back to the course fee ([[Software::courseFrom]]).
	 */
	public function courseFromPrice(): ?string
	{
		return Event::query()
			->published()->active()->upcoming()
			->whereHas('course', fn (Builder $courses) => $courses->published()
				->whereHas('software', fn (Builder $software) => $software->whereKey($this->getKey())))
			->with('course')
			->get()
			->filter(fn (Event $event) => $event->isBookable())
			->map(fn (Event $event) => $event->fee())
			->filter(fn (string $fee) => bccomp($fee, '0', 2) > 0)
			->sort(fn (string $a, string $b) => bccomp($a, $b, 2))
			->first();
	}

	/**
	 * *Kurs ab CHF …* as the homepage's tile says it ([[14-angebote]], #52,
	 * Marcel 2026-10-29): **the bookable price first**
	 * ([[Software::courseFromPrice]]); without one, **the lowest fee of its
	 * published courses**, flagged undated so the tile adds *Daten auf
	 * Anfrage* and promises no date. Null when no course has a fee: *Kurs auf
	 * Anfrage*, or nothing on an Angebot without courses.
	 *
	 * @return array{price: string, dated: bool}|null
	 */
	public function courseFrom(): ?array
	{
		if (($price = $this->courseFromPrice()) !== null) {
			return ['price' => $price, 'dated' => true];
		}

		$fee = $this->courses()->published()->pluck('fee')
			->map(fn ($fee) => (string) $fee)
			->filter(fn (string $fee) => is_numeric($fee) && bccomp($fee, '0', 2) > 0)
			->sort(fn (string $a, string $b) => bccomp($a, $b, 2))
			->first();

		return $fee !== null ? ['price' => $fee, 'dated' => false] : null;
	}

	/**
	 * *Lizenz ab CHF …*: the cheapest listed licence of its products
	 * ([[LicenceProduct::fromPrice]]). Since the plugins are Angebote of their
	 * own (#72) these are only its own: Rhinoceros does not read Bongo's 280.
	 */
	public function licenceFrom(): ?string
	{
		return $this->products->filter->isListed()
			->map->fromPrice()
			->filter()
			->sort(fn (string $a, string $b) => bccomp($a, $b, 2))
			->first();
	}

	/** Where its logo lives on the public disk ([[Software::logoUrl]]). */
	public const LOGOS = 'logos';

	/**
	 * **Its logo**, as a path the site serves (`/storage/logos/…`), or null:
	 * no logo, and nothing stands in for one (Marcel, 2026-11-17). A file on
	 * the public disk, not a [[Media]] row: the logo keeps its transparent
	 * ground and its exact shape ([[14-angebote]] *Logos*). Served through
	 * the `public/storage` link, which must be relative (`Deploy.md`, step 5).
	 */
	public function logoUrl(): ?string
	{
		return $this->logo ? '/storage/'.self::LOGOS.'/'.$this->logo : null;
	}

	/** Takes a new logo file, or none, and deletes the one it replaces. */
	public function replaceLogo(?string $file): void
	{
		$old = $this->logo;
		$this->update(['logo' => $file]);

		if ($old && $old !== $file) {
			Storage::disk('public')->delete(self::LOGOS.'/'.$old);
		}
	}

	/**
	 * **The picture over its pages** (the Angebot, *Was ist …?*, *Lizenzen*):
	 * its own first, else the first published course's that has one, as its
	 * tile on the homepage does (`card/angebot.blade.php`). Null when neither
	 * has one, and the pages then show none: until 2026-12-19 they drew an
	 * empty grey 16:9 box, which 32 of 33 Angebote showed on production
	 * (Christoph; VIAK uploads their own, [[14-angebote]]).
	 */
	public function heroImage(): ?Media
	{
		return $this->visuals()->first()
			?? $this->courses
				->filter(fn ($course) => $course->publish)
				->sortBy('order')
				->map(fn ($course) => $course->visuals()->first())
				->filter()
				->first();
	}

	/**
	 * *Beliebte Angebote* ([[14-angebote]]): flagged *Beliebt* itself, **or
	 * one of its published courses is**, so the flags VIAK set on courses
	 * keep counting now that the homepage shows Angebote, not courses.
	 */
	public function scopePopular(Builder $query): Builder
	{
		return $query->where(fn (Builder $either) => $either
			->where('featured', true)
			->orWhereHas('courses', fn (Builder $courses) => $courses->published()->featured()));
	}

	/** The courses' categories: the software list filters by them too. */
	public function categories(): BelongsToMany
	{
		return $this->belongsToMany(Category::class, 'software_category');
	}

	/**
	 * The testimonials **about** this software, as a course's
	 * ([[Course::testimonialsAbout]]): its page's *Kundenmeinungen*.
	 */
	public function testimonialsAbout(): MorphMany
	{
		return $this->morphMany(Testimonial::class, 'subject');
	}

	/** *Beliebte Angebote* on the homepage, beside the flagged courses ([[04-content]]). */
	public function scopeFeatured(Builder $query): Builder
	{
		return $query->where('featured', true);
	}

	/**
	 * On the site, as an Angebot ([[14-angebote]]): published, with a listed
	 * licence **or** a published course. Until 2026-10-29 only the first: the
	 * menu item was the shop, so a software only courses use (Blender,
	 * SketchUp, After Effects) had no page. Now it is an Angebot tagged *Kurs*.
	 */
	public function scopeOnSite(Builder $query): Builder
	{
		return $query->published()->where(fn (Builder $either) => $either
			->whereHas('products', fn (Builder $products) => $products->listed())
			->orWhereHas('courses', fn (Builder $courses) => $courses->published()));
	}

	/**
	 * What the Angebot holds, the tag on its tile ([[14-angebote]]): *Kurs &
	 * Software*, *Software* or *Kurs*. **Derived, never set**, so it cannot
	 * go stale: a listed licence makes it Software, a published course Kurs.
	 * Null for a software with neither, which is not on the site.
	 *
	 * Reads `has_licences` / `has_courses` when [[Software::scopeWithOffer]]
	 * loaded them, so a list asks once; otherwise it asks itself.
	 */
	public function offer(): ?string
	{
		$licences = (bool) ($this->attributes['has_licences'] ?? $this->products()->listed()->exists());
		$courses = (bool) ($this->attributes['has_courses'] ?? $this->courses()->published()->exists());

		// A plugin is a plugin wherever it is tagged (#72).
		$kind = $this->plugin ? 'Plugin' : 'Software';

		return match (true) {
			$licences && $courses => "Kurs & {$kind}",
			$licences => $kind,
			$courses => 'Kurs',
			default => null,
		};
	}

	/** What [[Software::offer]] reads, for a whole list in one query. */
	public function scopeWithOffer(Builder $query): Builder
	{
		return $query->withExists([
			'products as has_licences' => fn (Builder $products) => $products->listed(),
			'courses as has_courses' => fn (Builder $courses) => $courses->published(),
		]);
	}

	/**
	 * The title's slug, numbered if another software has it already, or if
	 * it is one of the lists the Angebot sits beside under `/de/angebote`
	 * (`kurse`, `software`): a software called *Software* gets `software-2`
	 * ([[14-angebote]]).
	 *
	 * @return array<string, string>
	 */
	public static function freeSlug(string $title): array
	{
		$base = Slug::forTitles($title !== '' ? $title : 'software');
		$reserved = collect(config('site.locales'))
			->flatMap(fn (string $locale) => [SiteUrl::segment('courses', $locale), SiteUrl::segment('software', $locale)])
			->all();

		for ($n = 1; ; $n++) {
			$slug = array_map(fn (string $slug) => $n === 1 ? $slug : "{$slug}-{$n}", $base);

			if (in_array($slug['de'], $reserved, true)) {
				continue;
			}

			if (! static::withTrashed()->where('slug->de', $slug['de'])->exists()) {
				return $slug;
			}
		}
	}
}
