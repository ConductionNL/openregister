<?php

/**
 * Row creation window
 *
 * Filters and sorts collected object rows by the creation instant of their
 * entity: an optional inclusive timestampStart / timestampEnd window and a
 * `created:asc|desc` order.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/public-audit-query-endpoint/tasks.md#task-1.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use DateTime;

/**
 * Filters and sorts rows of the shape `['entity' => ObjectEntity, ...]` by the entity's creation instant.
 *
 * @spec openspec/specs/public-audit-query-endpoint/spec.md#requirement-unified-audit-query-endpoint
 */
class RowCreationWindow {

	/**
	 * Filter rows by the (optional) timestampStart / timestampEnd ISO-8601 bounds.
	 *
	 * @param array<int, array<string, mixed>> $rows Rows collected so far.
	 * @param array<string, mixed> $filters Raw filters.
	 *
	 * @return array<int, array<string, mixed>> Filtered rows.
	 *
	 * @spec openspec/specs/public-audit-query-endpoint/spec.md#requirement-unified-audit-query-endpoint
	 */
	public function within(array $rows, array $filters): array {
		$bounds = [
			'start' => $this->parseTimestamp(value: $filters['timestampStart'] ?? null),
			'end' => $this->parseTimestamp(value: $filters['timestampEnd'] ?? null),
		];

		if ($bounds['start'] === null && $bounds['end'] === null) {
			return $rows;
		}

		return array_values(
			array_filter(
				$rows,
				fn (array $row): bool => $this->isWithinBounds(row: $row, bounds: $bounds)
			)
		);

	}//end within()

	/**
	 * Whether a row was created within the bounds; a row without a creation instant never is.
	 *
	 * @param array<string, mixed>                       $row    One collected row.
	 * @param array{start: DateTime|null, end: DateTime|null} $bounds The inclusive bounds; null is open.
	 *
	 * @return bool True when inside both bounds.
	 */
	private function isWithinBounds(array $row, array $bounds): bool {
		$created = $row['entity']->getCreated();
		if ($created === null) {
			return false;
		}

		$afterStart = $bounds['start'] === null || ($created < $bounds['start']) === false;
		$beforeEnd = $bounds['end'] === null || ($created > $bounds['end']) === false;

		return $afterStart === true && $beforeEnd === true;
	}//end isWithinBounds()

	/**
	 * Parse a filter value into a DateTime, tolerating invalid/absent input.
	 *
	 * @param mixed $value Raw filter value.
	 *
	 * @return DateTime|null Parsed timestamp, or null when absent/invalid.
	 */
	private function parseTimestamp($value): ?DateTime {
		if (is_string($value) === false || $value === '') {
			return null;
		}

		try {
			return new DateTime($value);
		} catch (\Exception $e) {
			return null;
		}

	}//end parseTimestamp()

	/**
	 * Sort rows per the `sort` filter (format `field:direction`), default `created:desc`.
	 *
	 * Only `created` is a supported sort field today; any other field falls
	 * back to the default so a bad/unknown sort value cannot error the request.
	 *
	 * @param array<int, array<string, mixed>> $rows Rows to sort.
	 * @param array<string, mixed> $filters Raw filters.
	 *
	 * @return array<int, array<string, mixed>> Sorted rows.
	 *
	 * @spec openspec/specs/public-audit-query-endpoint/spec.md#requirement-unified-audit-query-endpoint
	 */
	public function sorted(array $rows, array $filters): array {
		$sort  = (string)($filters['sort'] ?? 'created:desc');
		$order = array_pad(explode(':', $sort, 2), 2, 'desc')[1];

		$direction = 1;
		if (strtolower($order) === 'desc') {
			$direction = -1;
		}

		usort(
			$rows,
			static fn (array $a, array $b): int => $direction * self::createdOrder(a: $a['entity'], b: $b['entity'])
		);

		return $rows;
	}//end sorted()

	/**
	 * Order two entities by their creation time; 0 when either has none.
	 *
	 * @param object $a The first entity.
	 * @param object $b The second entity.
	 *
	 * @return int -1, 0 or 1.
	 *
	 * @spec openspec/specs/public-audit-query-endpoint/spec.md#requirement-unified-audit-query-endpoint
	 */
	private static function createdOrder(object $a, object $b): int {
		$aCreated = $a->getCreated();
		$bCreated = $b->getCreated();
		if ($aCreated === null || $bCreated === null) {
			return 0;
		}

		return $aCreated <=> $bCreated;
	}//end createdOrder()
}//end class
