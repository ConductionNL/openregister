<?php

/**
 * Every audit trail entry that matches the column filters, page by page, with no per-object scope.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Audit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

use LengthException;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\ReferencedAuditTrailInterface;

/**
 * Pages the trail by the mapper's column filters; the caller decides which entries count.
 */
class ReferencedAuditTrailEntries implements ReferencedAuditTrailInterface {

	/**
	 * Entries read per page.
	 */
	public const PAGE_SIZE = 200;

	/**
	 * The pages one walk may read before it is refused.
	 */
	public const MAX_PAGES = 500;

	/**
	 * Read actions are shown only to the groups named for them, so they are never walked here.
	 */
	private const READ_ACTIONS = ['read', 'reveal'];

	/**
	 * Create the walk.
	 *
	 * @param AuditTrailMapperInterface $mapper The audit trail mapper.
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	public function __construct(
		private readonly AuditTrailMapperInterface $mapper,
	) {
	}//end __construct()

	/**
	 * Every entry that matches the column filters, newest first.
	 *
	 * @param array<string, mixed> $filters Column filters.
	 *
	 * @return iterable<array<string, mixed>> The entries.
	 *
	 * @throws LengthException When the trail is longer than one walk allows.
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	#[\Override]
	public function referenced(array $filters): iterable {
		$columns = array_intersect_key($filters, array_flip(AuditTrailMapperInterface::QUERY_COLUMNS));
		for ($page = 0; $page < self::MAX_PAGES; $page++) {
			$batch = $this->page(columns: $columns, page: $page);
			yield from $this->rows(batch: $batch);
			if (count($batch) < self::PAGE_SIZE) {
				return;
			}
		}

		throw new LengthException('The audit trail is too long to count in one report; narrow the period or the filters.');
	}//end referenced()

	/**
	 * One page of the trail, newest first.
	 *
	 * @param array<string, mixed> $columns The column filters.
	 * @param int                  $page    The page, from 0.
	 *
	 * @return array<int, mixed> The entries.
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	private function page(array $columns, int $page): array {
		return $this->mapper->findTrail(
			query: new ListQuery(limit: self::PAGE_SIZE, offset: ($page * self::PAGE_SIZE), filters: $columns, sort: ['created' => 'DESC'])
		);
	}//end page()

	/**
	 * The rows of a page's entries, without the read entries.
	 *
	 * @param array<int, mixed> $batch The entries of one page.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	private function rows(array $batch): array {
		$entries = array_filter($batch, fn (mixed $entry): bool => $entry instanceof AuditTrail && $this->isRead(entry: $entry) === false);

		return array_values(array_map(fn (AuditTrail $entry): array => $this->row(entry: $entry), $entries));
	}//end rows()

	/**
	 * Whether the entry records a read of an object.
	 *
	 * @param AuditTrail $entry The entry.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	private function isRead(AuditTrail $entry): bool {
		return in_array(strtolower((string)$entry->getAction()), self::READ_ACTIONS, true);
	}//end isRead()

	/**
	 * The entry as a row, without what only an administrator may see.
	 *
	 * @param AuditTrail $entry The entry.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	private function row(AuditTrail $entry): array {
		$row = array_diff_key($entry->jsonSerialize(), array_flip(ReadableAuditTrailLister::WITHHELD_FIELDS));
		$row['changed'] = $entry->getChanged();

		return $row;
	}//end row()
}//end class
