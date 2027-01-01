<?php

/**
 * The merged feed's criteria, read from the wire names nextcloud-vue sends.
 *
 * `limit`, `kinds` (comma list), `reads`, `actor`, `from`, `until` and
 * `cursor` (epoch seconds or ISO 8601) become the options ActivityFeedMerge
 * reads. An unknown kind is dropped rather than passed on, and an unreadable
 * moment is no bound rather than the start of 1970.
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
 * @spec openspec/specs/integration-activity/spec.md#requirement-the-feed-filters-by-kind-and-period-and-exports
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration;

/**
 * Turns the feed's query parameters into merge options.
 *
 * @spec openspec/specs/integration-activity/spec.md#requirement-the-feed-filters-by-kind-and-period-and-exports
 */
final class ActivityFeedCriteria {

	/**
	 * The options for one page of the feed.
	 *
	 * @param array<string,mixed> $query      The query parameters.
	 * @param string|null         $visibility The effective visibility filter, decided by the caller's rights.
	 *
	 * @return ActivityFeedOptions The options.
	 *
	 * @spec openspec/specs/integration-activity/spec.md#requirement-the-feed-filters-by-kind-and-period-and-exports
	 */
	public function fromQuery(array $query, ?string $visibility): ActivityFeedOptions {
		return new ActivityFeedOptions(
			criteria: [
				'pageSize' => self::pageSizeOf(query: $query),
				'kinds' => self::kindsOf(query: $query),
				'includeReads' => in_array(strtolower((string)($query['reads'] ?? '')), ['1', 'true', 'yes'], true),
				'actor' => trim((string)($query['actor'] ?? '')),
				'visibility' => $visibility,
				'from' => $this->moment(value: ($query['from'] ?? null)),
				'until' => $this->moment(value: ($query['until'] ?? null)),
				'before' => $this->moment(value: ($query['cursor'] ?? null)),
			]
		);
	}//end fromQuery()

	/**
	 * The known kinds the comma-separated `kinds` parameter names, in its order; unknown ones are dropped.
	 *
	 * @param array<string,mixed> $query The query parameters.
	 *
	 * @return list<string>
	 */
	private static function kindsOf(array $query): array {
		return array_values(
			array_intersect(
				array_map('trim', explode(',', (string)($query['kinds'] ?? ''))),
				ActivityFeedMerge::KINDS
			)
		);
	}//end kindsOf()

	/**
	 * The page size the `limit` parameter asks for, or the default when it is absent or not a number.
	 *
	 * @param array<string,mixed> $query The query parameters.
	 *
	 * @return int
	 */
	private static function pageSizeOf(array $query): int {
		$limit = ($query['limit'] ?? ActivityFeedMerge::DEFAULT_PAGE_SIZE);
		if (is_numeric($limit) === false) {
			return ActivityFeedMerge::DEFAULT_PAGE_SIZE;
		}

		return (int)$limit;
	}//end pageSizeOf()

	/**
	 * A moment: epoch seconds or an ISO 8601 string.
	 *
	 * @param mixed $value The raw parameter.
	 *
	 * @return int|null The epoch, or null when absent or unreadable.
	 *
	 * @spec openspec/specs/integration-activity/spec.md#requirement-the-feed-filters-by-kind-and-period-and-exports
	 */
	public function moment(mixed $value): int|null {
		if (is_int($value) === true) {
			return $value;
		}

		return self::momentOfText(text: trim((string)$value));
	}//end moment()

	/**
	 * A moment written as text: digits are epoch seconds, anything else is read as a date.
	 *
	 * @param string $text The trimmed parameter.
	 *
	 * @return int|null The epoch, or null when empty or unreadable.
	 */
	private static function momentOfText(string $text): int|null {
		if ($text === '') {
			return null;
		}

		if (ctype_digit($text) === true) {
			return (int)$text;
		}

		$epoch = strtotime($text);
		if ($epoch === false) {
			return null;
		}

		return $epoch;
	}//end momentOfText()
}//end class
