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
use OCA\OpenRegister\Kernel\Contracts\ReadableAuditTrailInterface;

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
	 * Every readable entry that matches the column filters, newest first, read page by page.
	 *
	 * @param string               $userId  The user whose rights decide what is readable.
	 * @param array<string, mixed> $filters Column filters.
	 *
	 * @return iterable<array<string, mixed>>
	 *
	 * @throws LengthException While iterating, when the walk needs more than MAX_PAGES pages.
	 *
	 * @spec openspec/changes/report-audit-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-audit-trail
	 */
	#[\Override]
	public function readable(string $userId, array $filters): iterable {
		$query = $this->lister->query(filters: $filters);
		$cursor = null;
		for ($pages = 0; $pages < self::MAX_PAGES; $pages++) {
			$options = new TrailPageOptions(limit: ReadableAuditTrailLister::MAX_LIMIT, cursor: $cursor, query: $query);
			$page = $this->lister->page(userId: $userId, options: $options);
			yield from array_values($page['results'] ?? []);
			$cursor = ($page['nextCursor'] ?? null);
			if ($cursor === null) {
				return;
			}
		}

		throw new LengthException('The audit trail is too long to count in one report; narrow the period or the filters.');
	}//end readable()
}//end class
