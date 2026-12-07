<?php

/**
 * Who and what a merged feed row is scoped to: the actor and visibility filters.
 *
 * Applied inside the merge, not after it, so the counts per kind and the
 * cursor describe the rows the caller may see.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/integration-activity/spec.md#requirement-every-merged-feed-row-carries-a-visibility-and-the-feed-filters-on-it
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration;

/**
 * The actor and visibility admission of a normalised feed row.
 *
 * @spec openspec/specs/integration-activity/spec.md#requirement-every-merged-feed-row-carries-a-visibility-and-the-feed-filters-on-it
 */
final class ActivityFeedRowScope {

	/**
	 * Whether the row passes the actor and the visibility filter.
	 *
	 * @param array<string,mixed> $row     The normalised row.
	 * @param array<string,mixed> $options `actor` (empty = everyone) and `visibility` (`public`, `internal` or absent).
	 *
	 * @return bool True when admitted.
	 *
	 * @spec openspec/specs/integration-activity/spec.md#requirement-every-merged-feed-row-carries-a-visibility-and-the-feed-filters-on-it
	 */
	public function admits(array $row, array $options): bool {
		return self::admitsActor(row: $row, actor: ($options['actor'] ?? null))
			&& self::admitsVisibility(row: $row, wanted: ($options['visibility'] ?? null));
	}//end admits()

	/**
	 * A source row's visibility: `public` only when it says so, else `internal`.
	 *
	 * @param array<string,mixed> $row The source row.
	 *
	 * @return string `public` or `internal`.
	 *
	 * @spec openspec/specs/integration-activity/spec.md#requirement-every-merged-feed-row-carries-a-visibility-and-the-feed-filters-on-it
	 */
	public function visibilityOf(array $row): string {
		$declared = ($row['visibility'] ?? null);
		if (is_string($declared) === true && strtolower(trim($declared)) === 'public') {
			return 'public';
		}

		return 'internal';
	}//end visibilityOf()

	/**
	 * Whether the row's actor is the one asked for; no actor means every actor.
	 *
	 * @param array<string,mixed> $row   The normalised row.
	 * @param mixed               $actor The `actor` option.
	 *
	 * @return bool
	 */
	private static function admitsActor(array $row, mixed $actor): bool {
		return is_string($actor) === false || $actor === '' || $row['actor'] === $actor;
	}//end admitsActor()

	/**
	 * Whether the row's visibility is the one asked for; no filter admits all.
	 *
	 * @param array<string,mixed> $row    The normalised row.
	 * @param mixed               $wanted The `visibility` option.
	 *
	 * @return bool
	 */
	private static function admitsVisibility(array $row, mixed $wanted): bool {
		return ($wanted !== 'public' && $wanted !== 'internal') || $row['visibility'] === $wanted;
	}//end admitsVisibility()
}//end class
