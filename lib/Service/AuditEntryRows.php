<?php

/**
 * Audit Entry Rows
 *
 * Filters audit-entry rows by their creation time, sorts them by it and maps
 * one row to the shape the audit query answers.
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
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/public-audit-query-endpoint/spec.md#requirement-unified-audit-query-endpoint
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use DateTime;

/**
 * Time filter, sort and answer shape of the audit query's rows.
 *
 * @spec openspec/specs/public-audit-query-endpoint/spec.md#requirement-unified-audit-query-endpoint
 */
final class AuditEntryRows {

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
	public function applyTimestampFilter(array $rows, array $filters): array {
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

	}//end applyTimestampFilter()

	/**
	 * Whether a row was created within the bounds; a row without a creation instant never is.
	 *
	 * @param array<string, mixed>                       $row    One collected row.
	 * @param array{start: DateTime|null, end: DateTime|null} $bounds The inclusive bounds; null is open.
	 *
	 * @return bool True when inside both bounds.
	 *
	 * @spec openspec/specs/public-audit-query-endpoint/spec.md#requirement-unified-audit-query-endpoint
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
	 *
	 * @spec openspec/specs/public-audit-query-endpoint/spec.md#requirement-unified-audit-query-endpoint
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
	public function sortRows(array $rows, array $filters): array {
		$direction = $this->direction(filters: $filters);
		usort(
			$rows,
			static function (array $a, array $b) use ($direction): int {
				$aCreated = $a['entity']->getCreated();
				$bCreated = $b['entity']->getCreated();
				if ($aCreated === null || $bCreated === null) {
					return 0;
				}

				return $direction * ($aCreated <=> $bCreated);
			}
		);

		return $rows;
	}//end sortRows()

	/**
	 * The sort direction of `sort` (`created:asc` or `created:desc`, the default); any other
	 * field sorts on `created` too.
	 *
	 * @param array<string,mixed> $filters The query filters.
	 *
	 * @return int 1 ascending, -1 descending.
	 */
	private function direction(array $filters): int {
		$sort = (string)($filters['sort'] ?? 'created:desc');
		[, $order] = array_pad(explode(':', $sort, 2), 2, 'desc');
		if (strtolower($order) === 'desc') {
			return -1;
		}

		return 1;
	}//end direction()

	/**
	 * Map a collected row to the public response shape.
	 *
	 * Only what was logged is exposed — the audit entry's own object data —
	 * never the current state of whatever it describes.
	 *
	 * @param array<string, mixed> $row One row from {@see self::collectEntries()}.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/public-audit-query-endpoint/spec.md#requirement-unified-audit-query-endpoint
	 */
	public function mapEntry(array $row): array {
		$entity = $row['entity'];
		$data = $entity->getObject() ?? [];
		$createdIso = $entity->getCreated()?->format(DateTime::ATOM);

		return [
			'id' => $entity->getUuid(),
			'registerId' => $row['registerSlug'],
			'schemaId' => $row['schemaSlug'],
			'objectId' => ($data['objectId'] ?? null),
			'data' => $data,
			'created' => $createdIso,
			'userId' => $entity->getOwner(),
		];

	}//end mapEntry()
}//end class
