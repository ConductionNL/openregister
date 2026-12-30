<?php

/**
 * The moment a `firesAt` date value fires at.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/scheduled-lifecycle-transition/specs/object-lifecycle/spec.md#requirement-a-lifecycle-transition-may-fire-when-a-named-date-property-passes
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

use DateTimeImmutable;
use DateTimeZone;
use OCP\IConfig;
use Throwable;

/**
 * Reads a stored date value as the moment its transition fires.
 *
 * A `date-time` value fires as written. A `date` fires at the start of the
 * next day in the given zone: the date has passed once the whole day has.
 *
 * @spec openspec/changes/scheduled-lifecycle-transition/specs/object-lifecycle/spec.md#requirement-a-lifecycle-transition-may-fire-when-a-named-date-property-passes
 */
final class LifecycleFireMoment {

	/**
	 * The zone values are read in.
	 *
	 * @var DateTimeZone
	 */
	private readonly DateTimeZone $zone;

	/**
	 * Constructor.
	 *
	 * Nextcloud's container builds this reader itself (with an empty zone) wherever it is
	 * type-hinted, so the instance's `default_timezone` is read here: PHP's own default zone
	 * is UTC under Nextcloud, and a `date` would otherwise fire at UTC midnight.
	 *
	 * @param string       $zone   The zone a `date` and a `date-time` without offset are read in; empty is the instance's.
	 * @param IConfig|null $config Holds the instance's `default_timezone`; without it, or when it is unset, the server's zone.
	 */
	public function __construct(string $zone = '', ?IConfig $config = null) {
		if ($zone === '' && $config !== null) {
			$zone = $config->getSystemValueString('default_timezone', '');
		}

		$this->zone = self::zoneOrServer(zone: $zone);
	}//end __construct()

	/**
	 * The named zone, or the server's when the name is empty or no zone PHP knows.
	 *
	 * @param string $zone The zone name.
	 *
	 * @return DateTimeZone The zone.
	 */
	private static function zoneOrServer(string $zone): DateTimeZone {
		if ($zone !== '') {
			try {
				return new DateTimeZone($zone);
			} catch (\Exception $unknown) {
				// An unknown zone name reads values in the server's zone instead of failing every save.
			}
		}

		return new DateTimeZone(date_default_timezone_get());
	}//end zoneOrServer()

	/**
	 * The moment a date value fires at, or null when it holds no date.
	 *
	 * @param mixed       $value  The stored value.
	 * @param string|null $format The property's format: `date` or `date-time`.
	 *
	 * @return DateTimeImmutable|null The moment.
	 *
	 * @spec openspec/changes/scheduled-lifecycle-transition/specs/object-lifecycle/spec.md#requirement-a-lifecycle-transition-may-fire-when-a-named-date-property-passes
	 */
	public function of(mixed $value, ?string $format): ?DateTimeImmutable {
		$text = $this->textOf(value: $value);
		if ($text === null) {
			return null;
		}

		if ($format === 'date') {
			return $this->ofDate(value: $text);
		}

		return $this->ofDateTime(value: $text);
	}//end of()

	/**
	 * The trimmed text of a stored value, or null when it is not a non-empty string.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return string|null The trimmed text.
	 */
	private function textOf(mixed $value): ?string {
		if (is_string($value) === false) {
			return null;
		}

		$text = trim($value);
		if ($text === '') {
			return null;
		}

		return $text;
	}//end textOf()

	/**
	 * A `date` value as the start of the next day, or null when it is not a `Y-m-d` date.
	 *
	 * @param string $value The trimmed value.
	 *
	 * @return DateTimeImmutable|null The moment.
	 */
	private function ofDate(string $value): ?DateTimeImmutable {
		$day = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $this->zone);
		if ($day === false) {
			return null;
		}

		return $day->modify('+1 day');
	}//end ofDate()

	/**
	 * A `date-time` value as written, or null when PHP cannot read it.
	 *
	 * @param string $value The trimmed value.
	 *
	 * @return DateTimeImmutable|null The moment.
	 */
	private function ofDateTime(string $value): ?DateTimeImmutable {
		try {
			return new DateTimeImmutable($value, $this->zone);
		} catch (Throwable) {
			return null;
		}
	}//end ofDateTime()
}//end class
