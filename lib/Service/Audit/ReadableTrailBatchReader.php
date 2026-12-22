<?php

/**
 * ReadableTrailBatchReader - one batch of audit rows, as far as one caller may read
 *
 * Locates the objects a batch of audit rows points at in one cross-table
 * lookup and redacts each object's rows through the reader path of its
 * history, {@see ObjectHistoryForReaders::readerEntries()}. Split out of
 * {@see ReadableAuditTrailLister}, which keeps the walk over the raw trail.
 *
 * Every unknown resolves to absent: an object that does not resolve and any
 * throwable drop the rows.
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-is-readable-within-a-callers-own-scope
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use Throwable;

/**
 * Reads one batch of audit rows for a caller: located, redacted, by batch index.
 */
final class ReadableTrailBatchReader {

	/**
	 * Constructor.
	 *
	 * @param ObjectReaderInterface   $objectMapper Locates an entry's object across the magic tables.
	 * @param ObjectHistoryForReaders $history      Reads each object and redacts its entries as its history does.
	 */
	public function __construct(
		private readonly ObjectReaderInterface $objectMapper,
		private readonly ObjectHistoryForReaders $history,
	) {
	}//end __construct()

	/**
	 * The rows of this batch the caller may read, redacted, by batch index.
	 *
	 * The objects are located in one cross-table lookup, and each object is
	 * then read and its rows redacted once, however many rows point at it,
	 * and only when the walk reaches one of its rows: a page that fills early
	 * never redacts the objects behind it.
	 * Soft-deleted objects are NOT included. An entry whose object is gone
	 * stays on the admin surface, which is where the deletion itself is read.
	 *
	 * @param array<AuditTrail> $batch The candidate rows.
	 *
	 * @return ReadableTrailBatch The batch's redacted readable rows, by batch index, on demand.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-is-readable-within-a-callers-own-scope
	 */
	public function readerBatch(array $batch): ReadableTrailBatch {
		$groups = $this->indicesByObject(batch: $batch);
		$located = [];
		if ($groups !== []) {
			foreach ($this->locate(uuids: array_keys($groups)) as $object) {
				// The first object located under a uuid takes its rows, as before.
				$located[(string)$object->getUuid()] ??= $object;
			}
		}

		return new ReadableTrailBatch(
			batch: $batch,
			groups: $groups,
			located: $located,
			redact: fn (mixed $object, array $entries): array => $this->objectRows(object: $object, entries: $entries)
		);
	}//end readerBatch()

	/**
	 * The live objects the batch points at, in one cross-table lookup.
	 *
	 * @param array<int, string> $uuids The object uuids.
	 *
	 * @return array The located objects; empty when the lookup fails.
	 */
	private function locate(array $uuids): array {
		try {
			return $this->objectMapper->findMultiple(ids: $uuids);
		} catch (Throwable $e) {
			// Fail closed: an unresolvable batch means nothing is readable,
			// which hides rows rather than showing them.
			return [];
		}
	}//end locate()

	/**
	 * One object's rows of the batch, redacted as its history is, by batch index.
	 *
	 * @param ObjectEntity      $object  The located object; anything else is read as unreadable.
	 * @param array<AuditTrail> $entries Its rows of the batch, keyed by batch index, in order.
	 *
	 * @return array<int, array> The redacted rows; empty when the object's rows cannot all be read.
	 */
	private function objectRows(mixed $object, array $entries): array {
		if ($entries === []) {
			return [];
		}

		try {
			$redacted = $this->history->readerEntries(located: $object, rows: array_values($entries));
		} catch (Throwable $e) {
			return [];
		}

		if ($redacted === null || count($redacted) !== count($entries)) {
			return [];
		}

		return array_combine(array_keys($entries), $redacted);
	}//end objectRows()

	/**
	 * The batch indices of the rows, grouped by the object uuid they point at.
	 *
	 * @param array<AuditTrail> $batch The candidate rows.
	 *
	 * @return array<string, list<int>> The indices, by object uuid.
	 */
	private function indicesByObject(array $batch): array {
		$groups = [];
		foreach ($batch as $index => $entry) {
			$objectUuid = $entry->getObjectUuid();
			if ($objectUuid !== null && $objectUuid !== '') {
				$groups[$objectUuid][] = $index;
			}
		}

		return $groups;
	}//end indicesByObject()
}//end class
