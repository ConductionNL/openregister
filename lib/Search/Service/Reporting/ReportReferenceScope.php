<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * Keeps the audit trail entries whose referenced object a reader may read.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

/**
 * The reference scope of an audit trail source: an entry counts when the object it records a reference to is readable.
 *
 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
 */
class ReportReferenceScope {

	/**
	 * The entries whose referenced object the reader may read, in their order.
	 *
	 * An entry that records no reference is left out. When the readable set cannot be
	 * decided (the callable answers null) nothing is kept, so a failed check never discloses.
	 *
	 * @param iterable<array<string, mixed>>            $entries  The entries, as the trail shows them.
	 * @param string                                    $field    The recorded field holding the reference, such as `changed.agentId`.
	 * @param callable(array<string>): (array<string>|null) $readable The readable subset of the given uuids, or null when unknown.
	 *
	 * @return array<int, array<string, mixed>> The entries that count.
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	public function keep(iterable $entries, string $field, callable $readable): array {
		$recorded = new ReportRecordedFields();
		$held     = [];
		$uuids    = [];
		foreach ($entries as $entry) {
			$uuid = $recorded->value(entry: $entry, field: $field);
			if (is_string($uuid) === false || $uuid === '') {
				continue;
			}

			$held[]        = ['entry' => $entry, 'uuid' => $uuid];
			$uuids[$uuid] = true;
		}

		if ($held === []) {
			return [];
		}

		$allowed = $readable(array_keys($uuids));
		if ($allowed === null) {
			return [];
		}

		$allowed = array_flip($allowed);

		return array_values(
			array_map(
				static fn (array $item): array => $item['entry'],
				array_filter($held, static fn (array $item): bool => isset($allowed[$item['uuid']]) === true)
			)
		);
	}//end keep()
}//end class
