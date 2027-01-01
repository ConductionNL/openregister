<?php

/**
 * DestructionReviewEntriesInterface: the entries of a destruction list: assigning a reviewer and reading them back.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use InvalidArgumentException;

/**
 * The entries of a destruction list: assigning a reviewer and reading them back.
 *
 * A role of DestructionReviewServiceInterface; type a caller against the role it uses instead of the whole interface.
 */
interface DestructionReviewEntriesInterface {

	/**
	 * Make one person accountable for one entry.
	 *
	 * The moment of assignment is written down because the reminder pass needs
	 * it: "pending beyond the declared frequency" is a question about how long
	 * an entry has been waiting on somebody, and without an assignment time the
	 * only answer available is "since the list was made", which restarts nothing
	 * when an entry is handed to a second reviewer.
	 *
	 * @param array<string, mixed> $listData   The destruction list's own data.
	 * @param ReviewerAssignment   $assignment The entry's object uuid, the reviewer's user id (null to unassign) and the moment.
	 *
	 * @return array<string, mixed> The list data, with the entry assigned.
	 *
	 * @throws InvalidArgumentException When the list has no such entry, or the entry is decided.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function assignReviewer(array $listData, ReviewerAssignment $assignment): array;

	/**
	 * The entries of a destruction list, as a list.
	 *
	 * @param array<string, mixed> $listData The destruction list's own data.
	 *
	 * @return array<int, array<string, mixed>> The entries, empty when there are none.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function entries(array $listData): array;

	/**
	 * One entry, by the uuid of the object it is about.
	 *
	 * @param array<string, mixed> $listData  The destruction list's own data.
	 * @param string               $entryUuid The uuid of the object the entry is about.
	 *
	 * @return array<string, mixed>|null The entry, or null when the list has no such entry.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function entry(array $listData, string $entryUuid): ?array;

	/**
	 * The entries still waiting on somebody.
	 *
	 * @param array<string, mixed> $listData The destruction list's own data.
	 * @param PendingReviewQuery   $query    The list's uuid, carried onto each entry, the reviewer (every assigned entry when
	 *                                       null) and how long an entry must have waited.
	 *
	 * @return array<int, array<string, mixed>> The pending entries, each naming its list.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function pendingEntries(array $listData, PendingReviewQuery $query): array;

	/**
	 * The entries on this list that nobody is accountable for.
	 *
	 * A list is readable whether or not its entries are assigned, and an
	 * unassigned entry is NAMED rather than counted: "3 of 15 unassigned" tells
	 * a records officer there is work to do and not which work.
	 *
	 * @param array<string, mixed> $listData The destruction list's own data.
	 *
	 * @return array<int, array{uuid: string, title: string}> The unassigned entries.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function unassignedEntries(array $listData): array;

	/**
	 * How many entries each reviewer is holding.
	 *
	 * @param array<int, array<string, mixed>> $entries Pending entries, from pendingEntries().
	 *
	 * @return array<string, int> Reviewer user id mapped to their pending count.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function countByReviewer(array $entries): array;
}//end interface
