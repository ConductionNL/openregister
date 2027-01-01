<?php

/**
 * OpenRegister PlaceholderResolver
 *
 * Resolves time and session placeholders inside aggregation/calculation
 * annotation values. Shared by the parallel `aggregations-annotation`
 * and `calculations-annotation` changes so both write the same DSL.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Search
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/aggregations-backend-native/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Search;

use DateTimeImmutable;
use DateTimeZone;
use OCP\IUserSession;

/**
 * Resolves placeholder strings to concrete values.
 *
 * Supported placeholders:
 * - `$now`, `$startOfDay`, `$startOfWeek`, `$startOfMonth`, `$startOfYear`
 * - `$currentUser` (uid string, or empty when unauthenticated)
 *
 * Offset arithmetic on dates: `$now-7d`, `$startOfMonth-1` (month),
 * `$startOfYear+1` (year). Suffixes: `d`, `w`, `m`, `y`. Bare integer
 * after a date placeholder defaults to the placeholder's natural unit
 * (`$startOfMonth-1` = one month earlier).
 */
final class PlaceholderResolver implements PlaceholderResolverInterface {

	/**
	 * The `modify()` word of each offset unit; an unknown unit counts in days.
	 *
	 * @var array<string, string>
	 */
	private const OFFSET_UNIT_WORDS = ['d' => 'days', 'w' => 'weeks', 'm' => 'months', 'y' => 'years'];
	/**
	 * Constructor.
	 *
	 * @param IUserSession $userSession Session resolver for `$currentUser`.
	 */
	public function __construct(
		private readonly IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * Resolve a single value. Strings are parsed for placeholders;
	 * non-strings are passed through.
	 *
	 * @param mixed $value The value to resolve (typically a string placeholder).
	 *
	 * @return mixed Resolved value: DateTimeImmutable for date placeholders,
	 *               string for $currentUser, original value otherwise.
	 *
	 * @spec openspec/specs/aggregations-backend-native/spec.md
	 */
	#[\Override]
	public function resolve(mixed $value): mixed {
		if (is_string($value) === false || str_starts_with($value, '$') === false) {
			return $value;
		}

		if ($value === '$currentUser') {
			return ($this->userSession->getUser()?->getUID() ?? '');
		}

		return $this->resolveDate(expr: $value);
	}//end resolve()

	/**
	 * Recursively resolve placeholders inside an array.
	 *
	 * @param array<string, mixed> $values The array whose leaf values may contain placeholders.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/aggregations-backend-native/spec.md
	 */
	#[\Override]
	public function resolveArray(array $values): array {
		$resolved = [];
		foreach ($values as $key => $value) {
			if (is_array($value) === true) {
				$resolved[$key] = $this->resolveArray(values: $value);
				continue;
			}

			$resolved[$key] = $this->resolve(value: $value);
		}

		return $resolved;
	}//end resolveArray()

	/**
	 * Parse a date-style placeholder + optional offset into a DateTimeImmutable.
	 *
	 * @param string $expr The raw placeholder expression (e.g. `$now-7d`).
	 *
	 * @return mixed A DateTimeImmutable for known placeholders; the raw string when unknown.
	 */
	private function resolveDate(string $expr): mixed {
		$parsed = $this->parseDateExpression(expr: $expr);
		if ($parsed === null) {
			// Unknown placeholder — leave as-is for the caller to surface.
			return $expr;
		}

		$dateTime = $this->baseDate(base: $parsed['base']);
		$modifier = self::offsetModifier(sign: $parsed['sign'], unit: $parsed['unit']);
		if ($modifier === null) {
			return $dateTime;
		}

		return $dateTime->modify($modifier);
	}//end resolveDate()

	/**
	 * Split a date placeholder into base, signed offset and unit.
	 *
	 * `$now-7d`, `$startOfMonth+1` (unit defaults per base) or a bare base.
	 * Any `$word` base with an offset is accepted; an unknown bare base is not.
	 *
	 * @param string $expr The raw placeholder expression.
	 *
	 * @return array{base: string, sign: int, unit: string}|null Null when not a date placeholder.
	 */
	private function parseDateExpression(string $expr): ?array {
		if (preg_match('/^(\$[a-zA-Z]+)([+-]\d+)([dwmy]?)$/', $expr, $matches) === 1) {
			$unit = $matches[3];
			if ($unit === '') {
				$unit = $this->defaultUnitFor(base: $matches[1]);
			}

			return ['base' => $matches[1], 'sign' => (int)$matches[2], 'unit' => $unit];
		}

		if (in_array($expr, ['$now', '$startOfDay', '$startOfWeek', '$startOfMonth', '$startOfYear'], true) === true) {
			return ['base' => $expr, 'sign' => 0, 'unit' => $this->defaultUnitFor(base: $expr)];
		}

		return null;
	}//end parseDateExpression()

	/**
	 * The instant a placeholder base names, in the default timezone.
	 *
	 * @param string $base The placeholder base; an unknown base means now.
	 *
	 * @return DateTimeImmutable
	 */
	private function baseDate(string $base): DateTimeImmutable {
		$now = new DateTimeImmutable('now', new DateTimeZone(date_default_timezone_get()));
		return match ($base) {
			'$now' => $now,
			'$startOfDay' => $now->modify('today'),
			'$startOfWeek' => $now->modify('monday this week'),
			'$startOfMonth' => $now->modify('first day of this month')->modify('today'),
			'$startOfYear' => $now->modify('first day of January ' . $now->format('Y'))->modify('today'),
			default => $now,
		};
	}//end baseDate()

	/**
	 * The `modify()` string that shifts an instant by a signed number of units.
	 *
	 * @param int    $sign Signed offset; 0 means no shift.
	 * @param string $unit One of `d`, `w`, `m`, `y`.
	 *
	 * @return string|null The modifier, or null when the instant stays as it is.
	 */
	private static function offsetModifier(int $sign, string $unit): ?string {
		if ($sign === 0) {
			return null;
		}

		$unitWord = (self::OFFSET_UNIT_WORDS[$unit] ?? 'days');

		$signChar = '+';
		if ($sign < 0) {
			$signChar = '-';
		}

		return sprintf('%s%d %s', $signChar, abs($sign), $unitWord);
	}//end offsetModifier()

	/**
	 * Pick the natural unit suffix for a date placeholder.
	 *
	 * @param string $base The placeholder base (e.g. `$startOfWeek`).
	 *
	 * @return string One of `d`, `w`, `m`, `y`.
	 */
	private function defaultUnitFor(string $base): string {
		return match ($base) {
			'$startOfWeek' => 'w',
			'$startOfMonth' => 'm',
			'$startOfYear' => 'y',
			default => 'd',
		};
	}//end defaultUnitFor()
}//end class
