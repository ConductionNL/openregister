<?php

/**
 * A grouped report section limited to the group keys of another section.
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
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-be-limited-to-the-members-of-another-section
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;

/**
 * Orders a template's sections so a section named by `within` is computed
 * first, and limits a section's groups to the keys of the section it names.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-be-limited-to-the-members-of-another-section
 */
final class ReportSectionWithin {

	/**
	 * The positions of the sections in the order they are computed: a section
	 * after the section its `within` names, otherwise in the template's order.
	 *
	 * @param array<int, array<string, mixed>> $sections The template's sections.
	 *
	 * @return list<int> The positions.
	 *
	 * @throws InvalidArgumentException When a `within` names no grouped section, or sections name each other.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-be-limited-to-the-members-of-another-section
	 */
	public function computingOrder(array $sections): array {
		$byKey    = self::positionsByKey(sections: $sections);
		$walk  = ['sections' => $sections, 'byKey' => $byKey, 'state' => [], 'order' => []];
		foreach (array_keys($sections) as $position) {
			self::visit(walk: $walk, position: $position);
		}

		return $walk['order'];
	}//end computingOrder()

	/**
	 * The section's data limited to the given group keys, with `withinCount`.
	 *
	 * @param array<string, mixed> $data The section's data.
	 * @param list<string>         $keys The group keys of the section it names.
	 *
	 * @return array<string, mixed> The limited data.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-be-limited-to-the-members-of-another-section
	 */
	public function limited(array $data, array $keys): array {
		$wanted = array_fill_keys($keys, true);
		$groups = array_filter(
			(array)($data['groups'] ?? []),
			static fn (mixed $group): bool => is_array($group) === true && isset($wanted[(string)($group['key'] ?? '')]) === true
		);

		return ['groups' => array_values($groups), 'withinCount' => count($wanted)] + $data;
	}//end limited()

	/**
	 * The group keys of a section's data.
	 *
	 * @param array<string, mixed> $data The section's data.
	 *
	 * @return list<string> The keys.
	 *
	 * @spec openspec/changes/report-section-within/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-be-limited-to-the-members-of-another-section
	 */
	public function keysOf(array $data): array {
		$keys = [];
		foreach ((array)($data['groups'] ?? []) as $group) {
			if (is_array($group) === true && array_key_exists('key', $group) === true) {
				$keys[] = (string)$group['key'];
			}
		}

		return array_values(array_unique($keys));
	}//end keysOf()

	/**
	 * The position of every keyed section.
	 *
	 * @param array<int, array<string, mixed>> $sections The sections.
	 *
	 * @return array<string, int> Position by key.
	 */
	private static function positionsByKey(array $sections): array {
		$byKey = [];
		foreach ($sections as $position => $section) {
			if (is_string($section['key'] ?? null) === true && $section['key'] !== '') {
				$byKey[$section['key']] = $position;
			}
		}

		return $byKey;
	}//end positionsByKey()

	/**
	 * Place a section after the section it names, depth first.
	 *
	 * The walk holds the sections, their positions by key, 'busy' or 'done' per
	 * position (`state`), and the order so far (`order`).
	 *
	 * @param array<string, mixed> $walk     The walk, updated in place.
	 * @param int                  $position The section to place.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a `within` cannot be met.
	 *
	 * @spec openspec/changes/report-section-keep-groups/specs/rapportage-bi-export/spec.md#requirement-a-grouped-report-section-keeps-only-the-groups-that-reach-a-figure
	 */
	private static function visit(array &$walk, int $position): void {
		if (($walk['state'][$position] ?? '') === 'done') {
			return;
		}

		if (($walk['state'][$position] ?? '') === 'busy') {
			throw new InvalidArgumentException(sprintf('Section %d is limited to itself through `within`; remove the cycle', $position));
		}

		$walk['state'][$position] = 'busy';
		foreach (self::firstPositions(walk: $walk, position: $position) as $first) {
			self::visit(walk: $walk, position: $first);
		}

		$walk['state'][$position] = 'done';
		$walk['order'][]          = $position;
	}//end visit()

	/**
	 * The positions of the sections a section is computed after.
	 *
	 * @param array{sections: array<int, array<string, mixed>>, byKey: array<string, int>} $walk     The sections and their positions by key.
	 * @param int                                                                         $position The section.
	 *
	 * @return list<int> The positions.
	 *
	 * @throws InvalidArgumentException When a `within`, expression or `keep` cannot be met.
	 *
	 * @spec openspec/changes/report-section-keep-groups/specs/rapportage-bi-export/spec.md#requirement-a-grouped-report-section-keeps-only-the-groups-that-reach-a-figure
	 */
	private static function firstPositions(array $walk, int $position): array {
		$named   = self::namedPosition(walk: $walk, position: $position);
		$leading = [];
		if ($named !== null) {
			$leading = [$named];
		}

		return array_merge(
			$leading,
			self::expressionPositions(walk: $walk, position: $position),
			self::keepPositions(walk: $walk, position: $position)
		);
	}//end firstPositions()

	/**
	 * The position of the section a section's `within` names, or null without one.
	 *
	 * @param array{sections: array<int, array<string, mixed>>, byKey: array<string, int>} $walk     The sections and their positions by key.
	 * @param int                                                                         $position The section.
	 *
	 * @return int|null The named section's position.
	 *
	 * @throws InvalidArgumentException When the named section is missing or not grouped, or the section is not grouped.
	 */
	private static function namedPosition(array $walk, int $position): ?int {
		$section = $walk['sections'][$position];
		$within  = ($section['within'] ?? null);
		if ($within === null) {
			return null;
		}

		$named = self::positionOfKey(walk: $walk, key: $within);
		if (self::isGroupedAt(walk: $walk, position: $named) === false || self::isGrouped(section: $section) === false) {
			$message = 'Section %d names `within` %s, which MUST be the key of another grouped section, and it MUST be grouped itself';
			throw new InvalidArgumentException(sprintf($message, $position, (string)json_encode($within)));
		}

		self::refuseCombinations(section: $section, position: $position);

		return $named;
	}//end namedPosition()

	/**
	 * The position of the section a `within` names, or null when it names none.
	 *
	 * @param array{sections: array<int, array<string, mixed>>, byKey: array<string, int>} $walk The sections and their positions by key.
	 * @param mixed                                                                         $key  The `within` value.
	 *
	 * @return int|null The named section's position.
	 */
	private static function positionOfKey(array $walk, mixed $key): ?int {
		if (is_string($key) === false) {
			return null;
		}

		return ($walk['byKey'][$key] ?? null);
	}//end positionOfKey()

	/**
	 * Whether the section at a position exists and is grouped.
	 *
	 * @param array{sections: array<int, array<string, mixed>>, byKey: array<string, int>} $walk     The sections and their positions by key.
	 * @param int|null                                                                    $position The position, null when none.
	 *
	 * @return bool
	 */
	private static function isGroupedAt(array $walk, ?int $position): bool {
		return $position !== null && self::isGrouped(section: $walk['sections'][$position]) === true;
	}//end isGroupedAt()

	/**
	 * Refuse a `within` section that also asks for a comparison or several years.
	 *
	 * @param array<string, mixed> $section  The section.
	 * @param int                  $position The section's position, for the message.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the section combines `within` with a comparison or `years`.
	 */
	private static function refuseCombinations(array $section, int $position): void {
		foreach (['compareWithPreviousYear', 'compareWithPreviousPeriod'] as $option) {
			if (($section[$option] ?? false) === true) {
				throw new InvalidArgumentException(sprintf('Section %d cannot combine `within` with `%s`', $position, $option));
			}
		}

		if (($section['years'] ?? 1) !== 1) {
			throw new InvalidArgumentException(sprintf('Section %d cannot combine `within` with `years`', $position));
		}
	}//end refuseCombinations()

	/**
	 * The positions of the sections a metric section's expression names with WITHIN or GROUPS.
	 *
	 * @param array{sections: array<int, array<string, mixed>>, byKey: array<string, int>} $walk     The sections and their positions by key.
	 * @param int                                                                         $position The section.
	 *
	 * @return list<int> The named sections' positions.
	 *
	 * @throws InvalidArgumentException When the expression names a key no section has.
	 */
	private static function expressionPositions(array $walk, int $position): array {
		$expression = (string)($walk['sections'][$position]['expression'] ?? '');
		if (preg_match_all('/\b(?:WITHIN|GROUPS)\s*\(\s*([A-Za-z_][A-Za-z0-9_.]*)\s*\)/i', $expression, $matches) === 0) {
			return [];
		}

		$positions = [];
		foreach (array_unique($matches[1]) as $key) {
			if (isset($walk['byKey'][$key]) === false) {
				$message = 'Section %d names section "%s" in its expression, which no section has as its key';
				throw new InvalidArgumentException(sprintf($message, $position, $key));
			}

			$positions[] = $walk['byKey'][$key];
		}

		return $positions;
	}//end expressionPositions()

	/**
	 * The positions of the `total` sections a section's `keep` names.
	 *
	 * @param array{sections: array<int, array<string, mixed>>, byKey: array<string, int>} $walk     The sections and their positions by key.
	 * @param int                                                                         $position The section.
	 *
	 * @return list<int> The named sections' positions.
	 *
	 * @throws InvalidArgumentException When `keep` names a key that is not a `total` section.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportSectionKeep::namedKeys reads the section alone.
	 *
	 * @spec openspec/changes/report-section-keep-groups/specs/rapportage-bi-export/spec.md#requirement-a-grouped-report-section-keeps-only-the-groups-that-reach-a-figure
	 */
	private static function keepPositions(array $walk, int $position): array {
		$positions = [];
		foreach (ReportSectionKeep::namedKeys(section: $walk['sections'][$position]) as $key) {
			$at = ($walk['byKey'][$key] ?? null);
			if ($at === null || (string)($walk['sections'][$at]['type'] ?? '') !== 'total') {
				throw new InvalidArgumentException(sprintf('Section %d names "%s" in `keep`, which MUST be the key of a `total` section', $position, $key));
			}

			$positions[] = $at;
		}

		return $positions;
	}//end keepPositions()

	/**
	 * Whether a section is grouped.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return bool
	 */
	private static function isGrouped(array $section): bool {
		return (string)($section['type'] ?? 'grouped') === 'grouped';
	}//end isGrouped()
}//end class
