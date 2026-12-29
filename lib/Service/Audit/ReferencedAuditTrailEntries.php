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
	 */
	#[\Override]
	public function referenced(array $filters): iterable {
		$columns = array_intersect_key($filters, array_flip(AuditTrailMapperInterface::QUERY_COLUMNS));
		for ($page = 0; $page < self::MAX_PAGES; $page++) {
			$batch = $this->mapper->findTrail(
				query: new ListQuery(limit: self::PAGE_SIZE, offset: ($page * self::PAGE_SIZE), filters: $columns, sort: ['created' => 'DESC'])
			);
			foreach ($batch as $entry) {
				if ($entry instanceof AuditTrail === true && $this->isRead(entry: $entry) === false) {
					yield $this->row(entry: $entry);
				}
			}

			if (count($batch) < self::PAGE_SIZE) {
				return;
			}
		}

		throw new LengthException('The audit trail is too long to count in one report; narrow the period or the filters.');
	}//end referenced()

	/**
	 * Whether the entry records a read of an object.
	 *
	 * @param AuditTrail $entry The entry.
	 *
	 * @return bool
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
	 */
	private function row(AuditTrail $entry): array {
		$row = array_diff_key($entry->jsonSerialize(), array_flip(ReadableAuditTrailLister::WITHHELD_FIELDS));
		$row['changed'] = $entry->getChanged();

		return $row;
	}//end row()
}//end class
