<?php

/**
 * ObjectChangesReaderInterface: One audit row by id, and the changes and reads recorded for objects, walked by object, identifier or reader.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core\Audit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core\Audit;

use DateTime;
use OCA\OpenRegister\Db\AuditTrail;

/**
 * One audit row by id, and the changes and reads recorded for objects, walked by object, identifier or reader.
 *
 * A role of {@see \OCA\OpenRegister\Db\AuditTrailMapperInterface}, which extends it.
 */
interface ObjectChangesReaderInterface
{

	/**
	 * Finds an audit trail by id
	 *
	 * @param int $id The id of the audit trail
	 *
	 * @return AuditTrail The audit trail
	 */
	public function find(int $id): AuditTrail;

	/**
	 * The change history of one object, oldest first, for deriving a projection.
	 *
	 * Purged rows are excluded, not skipped afterwards: a tombstoned row's
	 * `changed` is an empty object, so including it would read as "every field
	 * became nothing at that moment" and write an interval that never happened.
	 *
	 * @param string $objectUuid The object.
	 * @param int    $limit      Most rows to read.
	 *
	 * @return array<int, array{created: string, changed: array}> The changes.
	 *
	 * @spec openspec/changes/search-over-history-and-an-administered-dictionary/specs/zoeken-filteren/spec.md
	 */
	public function findChangesForObject(string $objectUuid, int $limit = 1000): array;

	/**
	 * Object uuids carrying audit rows, in uuid order, after a cursor.
	 *
	 * The cursor is what makes a rebuild resumable: a run takes the next batch
	 * and stops, and the next run starts where it left off rather than at the
	 * beginning of a table with millions of rows in it.
	 *
	 * @param string $afterUuid The cursor; '' starts at the beginning.
	 * @param int    $limit     Most uuids to return.
	 *
	 * @return string[] The uuids.
	 *
	 * @psalm-return list<string>
	 *
	 * @spec openspec/changes/search-over-history-and-an-administered-dictionary/specs/zoeken-filteren/spec.md
	 */
	public function findObjectUuidsAfter(string $afterUuid, int $limit): array;

	/**
	 * The newest purged moment per object, for pruning what derives from it.
	 *
	 * A projection is derived data. When the payload it was derived from is
	 * destroyed, the derivation has to go too, or a filter answers about a
	 * record nothing else can show.
	 *
	 * @param int $limit Most objects to report on.
	 *
	 * @return array<string, string> object uuid => newest purged row's `created`.
	 *
	 * @spec openspec/changes/search-over-history-and-an-administered-dictionary/specs/zoeken-filteren/spec.md
	 */
	public function findPurgedHorizons(int $limit): array;

	/**
	 * Get the audit trail entries made after a point in an object's history
	 *
	 * These are the entries a revert to that point undoes, newest first. The
	 * object is matched on `object_uuid`: the table has no `object_id` column,
	 * and a filter on one made every revert fail (#4161).
	 *
	 * - A DateTime returns the entries created at or after it.
	 * - An audit trail id (int or numeric string) returns this object's entries
	 *   after that entry, so a revert to it restores the state it recorded.
	 * - A semantic version returns the entries after the last one that recorded
	 *   that version.
	 * - Null returns every entry of the object.
	 *
	 * @param string                   $objectUuid The object UUID
	 * @param DateTime|int|string|null $until      DateTime, AuditTrail ID, or semantic version
	 *
	 * @return AuditTrail[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\AuditTrail>
	 *
	 * @spec openspec/specs/content-versioning/spec.md
	 */
	public function findByObjectUntil(string $objectUuid, DateTime|int|string|null $until = null): array;

	/**
	 * Find audit trail entries by identifier.
	 *
	 * Searches the changed JSON field for entries matching the given identifier,
	 * grouped by schema.
	 *
	 * @param string $identifier The identifier to search for
	 *
	 * @return array Matching audit trail entries grouped by schema
	 */
	public function findByIdentifier(string $identifier): array;

	/**
	 * The objects one user read most recently, newest first.
	 *
	 * One row per object: the latest `read` entry this user has on the audit
	 * trail, capped at `$limit`. The (user, action, object_uuid, created)
	 * index narrows the rows; the cause is read from each candidate row.
	 *
	 * Only a read the person made counts: cause `person`, or empty for a row
	 * written before causes were recorded. A `lookup` (a guard, a relation
	 * lookup, an agent tool) and a read inside an import, rule, migration,
	 * scheduled job or cascade stay on the audit trail and stay out of the
	 * history (`recently-opened-means-opened`).
	 *
	 * A tombstoned row (retention purge) carries an empty `user`, so it never
	 * matches a uid and drops out of every history by itself.
	 *
	 * @param string $userId The reader's uid.
	 * @param int    $limit  How many objects to answer at most.
	 *
	 * @return array<string, string> Object uuid => ISO 8601 moment of the latest read, newest first.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-recently-opened-is-read-from-the-audit-trail
	 * @spec openspec/specs/object-interactions/spec.md#requirement-only-a-person-opening-an-object-counts-as-recently-opened
	 */
	public function findLatestReadsByUser(string $userId, int $limit = 100): array;

}//end interface
