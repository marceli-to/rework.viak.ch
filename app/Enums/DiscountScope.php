<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What a discount code takes money off ([[13-checkout]], *Software codes*).
 * Every code from before 2026-12-14 is a course code, which is all a code
 * could be until then (#3).
 */
enum DiscountScope: string
{
	case Courses = 'courses';
	case Software = 'software';
	case Both = 'both';

	public function label(): string
	{
		return match ($this) {
			self::Courses => 'Kurse',
			self::Software => 'Software',
			self::Both => 'Kurse und Software',
		};
	}

	public function coversCourses(): bool
	{
		return $this !== self::Software;
	}

	public function coversSoftware(): bool
	{
		return $this !== self::Courses;
	}
}
