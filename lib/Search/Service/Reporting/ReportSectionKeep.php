<?php

/**
 * A grouped report section that keeps only the groups whose figure reaches a value.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/report-section-keep-groups/specs/rapportage-bi-export/spec.md#requirement-a-grouped-report-section-keeps-only-the-groups-that-reach-a-figure
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;

/**
 * Reads a section's `keep` option (`atLeast`, `atMost`: a number or the key of
 * a `total` section) and drops the groups whose figure falls outside it.
 *
 * @spec openspec/changes/report-section-keep-groups/specs/rapportage-bi-export/spec.md#requirement-a-grouped-report-section-keeps-only-the-groups-that-reach-a-figure
 */
final class ReportSectionKeep {

	/**
	 * The bounds a `keep` may carry.
	 *
	 * @var list<string>
	 */
	public const BOUNDS = ['atLeast', 'atMost'];

	/**
	 * The value of each keyed `total` section computed so far.
	 *
	 * @var array<string, int|float>
	 */
	private readonly array $totals;

	/**
	 * Constructor.
	 *
	 * @param array<string, int|float> $totals The value of each keyed `total` section computed so far.
	 *
	 * @spec openspec/changes/report-section-keep-groups/specs/rapportage-bi-export/spec.md#requirement-a-grouped-report-section-keeps-only-the-groups-that-reach-a-figure
	 */
	public function __construct(array $totals=[]) {
		$this->totals = $totals;
	}//end __construct()

	/**
	 * The section keys a section's `keep` names.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return list<string> The keys, empty without a `keep`.
	 *
	 * @throws InvalidArgumentException When the `keep` is malformed or on a section that is not grouped.
	 *
	 * @spec openspec/changes/report-section-keep-groups/specs/rapportage-bi-export/spec.md#requirement-a-grouped-report-section-keeps-only-the-groups-that-reach-a-figure
	 */
	public static function namedKeys(array $section): array {
		return array_values(array_filter(self::bounds(section: $section), 'is_string'));
	}//end namedKeys()

	/**
	 * The section's data with the groups outside its `keep` removed.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param array<string, mixed> $data    The section's data.
	 *
	 * @return array<string, mixed> The data.
	 *
	 * @throws InvalidArgumentException When a bound names a section that is not a computed total.
	 *
	 * @spec openspec/changes/report-section-keep-groups/specs/rapportage-bi-export/spec.md#requirement-a-grouped-report-section-keeps-only-the-groups-that-reach-a-figure
	 */
	public function apply(array $section, array $data): array {
		$bounds = self::bounds(section: $section);
		if ($bounds === []) {
			return $data;
		}

		$range = [$this->limit(bound: ($bounds['atLeast'] ?? -INF)), $this->limit(bound: ($bounds['atMost'] ?? INF))];
		$kept  = array_filter(
			(array)($data['groups'] ?? []),
			static fn (mixed $group): bool => is_array($group) === true && self::meets(value: ($group['value'] ?? null), range: $range) === true
		);

		return ['groups' => array_values($kept)] + $data;
	}//end apply()

	/**
	 * Whether a group's figure is inside the range.
	 *
	 * @param mixed                  $value The group's figure.
	 * @param array{0: float, 1: float} $range The lowest and highest figure kept.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/report-section-keep-groups/specs/rapportage-bi-export/spec.md#requirement-a-grouped-report-section-keeps-only-the-groups-that-reach-a-figure
	 */
	private static function meets(mixed $value, array $range): bool {
		return (is_int($value) === true || is_float($value) === true) && $value >= $range[0] && $value <= $range[1];
	}//end meets()

	/**
	 * A bound as a number.
	 *
	 * @param int|float|string $bound A number or a section key.
	 *
	 * @return int|float The limit.
	 *
	 * @throws InvalidArgumentException When the key is not a computed total.
	 *
	 * @spec openspec/changes/report-section-keep-groups/specs/rapportage-bi-export/spec.md#requirement-a-grouped-report-section-keeps-only-the-groups-that-reach-a-figure
	 */
	private function limit(int|float|string $bound): int|float {
		if (is_string($bound) === false) {
			return $bound;
		}

		if (isset($this->totals[$bound]) === false) {
			throw new InvalidArgumentException(sprintf('`keep` names section "%s", which MUST be a keyed `total` section', $bound));
		}

		return $this->totals[$bound];
	}//end limit()

	/**
	 * The bounds of a section's `keep`, by name.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return array<string, int|float|string> The bounds.
	 *
	 * @throws InvalidArgumentException When `keep` is malformed or on a section that is not grouped.
	 *
	 * @spec openspec/changes/report-section-keep-groups/specs/rapportage-bi-export/spec.md#requirement-a-grouped-report-section-keeps-only-the-groups-that-reach-a-figure
	 */
	private static function bounds(array $section): array {
		$keep = ($section['keep'] ?? null);
		if ($keep === null) {
			return [];
		}

		if ((string)($section['type'] ?? 'grouped') !== 'grouped') {
			throw new InvalidArgumentException('`keep` is only for grouped sections');
		}

		self::assertBounds(keep: $keep);

		return $keep;
	}//end bounds()

	/**
	 * Refuse a `keep` that is not an object of known bounds that are numbers or section keys.
	 *
	 * @param mixed $keep The `keep` value.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When it is malformed.
	 *
	 * @spec openspec/changes/report-section-keep-groups/specs/rapportage-bi-export/spec.md#requirement-a-grouped-report-section-keeps-only-the-groups-that-reach-a-figure
	 */
	private static function assertBounds(mixed $keep): void {
		if (is_array($keep) === false || $keep === [] || array_diff(array_keys($keep), self::BOUNDS) !== []) {
			throw new InvalidArgumentException('`keep` MUST be an object with `atLeast` and/or `atMost`');
		}

		if (array_filter($keep, [self::class, 'isBound']) !== $keep) {
			throw new InvalidArgumentException('A `keep` bound MUST be a number or the key of a `total` section');
		}
	}//end assertBounds()

	/**
	 * Whether a value is a number or a non-empty section key.
	 *
	 * @param mixed $bound The value.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/report-section-keep-groups/specs/rapportage-bi-export/spec.md#requirement-a-grouped-report-section-keeps-only-the-groups-that-reach-a-figure
	 */
	public static function isBound(mixed $bound): bool {
		return is_int($bound) === true || is_float($bound) === true || (is_string($bound) === true && $bound !== '');
	}//end isBound()
}//end class
