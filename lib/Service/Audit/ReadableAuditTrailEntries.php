<?php
/**
 * Every audit trail entry one user may read, page by page through the scoped list.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Audit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/report-audit-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-audit-trail
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

use LengthException;
use OCA\OpenRegister\Kernel\Contracts\Compliance\ReadableAuditTrailInterface;

/**
 * Walks the scoped audit list to its end, so a reader of the trail counts
 * exactly the entries that list would show the user, and no others.
 */
class ReadableAuditTrailEntries implements ReadableAuditTrailInterface {

	/**
	 * The most pages one walk may ask for.
	 *
	 * Each page inspects at most ReadableAuditTrailLister::SCAN_BUDGET raw rows,
	 * so this bounds a walk at a few million rows. Past it the walk is refused
	 * rather than cut short: a count over part of the trail would look complete.
	 *
	 * @var int
	 */
	public const MAX_PAGES = 1000;

	/**
	 * Constructor.
	 *
	 * @param ReadableAuditTrailListerInterface $lister The scoped audit list.
	 */
	public function __construct(
		private readonly ReadableAuditTrailListerInterface $lister,
	) {
	}//end __construct()

	/**
	 * Hand every readable entry that matches the column filters to a visitor, newest first.
	 *
	 * @param string                                $userId  The user whose rights decide what is readable.
	 * @param array<string, mixed>                  $filters Column filters.
	 * @param callable(array<string, mixed>): void $visit   Called once per readable entry.
	 *
	 * @return int How many entries were handed to the visitor.
	 *
	 * @throws LengthException When the walk needs more than MAX_PAGES pages.
	 *
	 * @spec openspec/changes/report-audit-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-audit-trail
	 */
	#[\Override]
	public function eachReadable(string $userId, array $filters, callable $visit): int {
		$query = $this->lister->query(filters: $filters);
		$cursor = null;
		$count = 0;
		for ($pages = 0; $pages < self::MAX_PAGES; $pages++) {
			$page = $this->lister->page(
				userId: $userId,
				options: new TrailPageOptions(limit: ReadableAuditTrailLister::MAX_LIMIT, cursor: $cursor, query: $query)
			);
			foreach (($page['results'] ?? []) as $entry) {
				$visit($entry);
				$count++;
			}

			$cursor = ($page['nextCursor'] ?? null);
			if ($cursor === null) {
				return $count;
			}
		}

		throw new LengthException('The audit trail is too long to count in one report; narrow the period or the filters.');
	}//end eachReadable()
}//end class
