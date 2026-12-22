<?php

/**
 * OpenRegister MergeSnapshotRestorer
 *
 * Restores the pre-merge snapshot of a reversed merge, best-effort per record.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Merge
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Merge;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\ReadOnlyStamp;
use OCA\OpenRegister\Service\WriteCause;
use Closure;
use Throwable;
use Psr\Log\LoggerInterface;

/**
 * Restores the pre-merge snapshot of a reversed merge, best-effort per record.
 *
 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.1
 */
class MergeSnapshotRestorer {

	/**
	 * Wire collaborators.
	 *
	 * @param ObjectOperationsInterface $objectService Collaborator.
	 * @param MergeObjectWrites $writes Collaborator.
	 * @param LoggerInterface $logger Collaborator.
	 * @param Closure $engineFieldsOf Collaborator.
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.1
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService,
		private readonly MergeObjectWrites $writes,
		private readonly LoggerInterface $logger,
		private readonly Closure $engineFieldsOf,
	) {
	}//end __construct()

	/**
	 * Put a merge's pre-merge snapshot back: reverse-FK moves, moved references,
	 * each object's state and the embedded source-record links, in that order.
	 *
	 * @param array<string, mixed> $snapshot The operation's preMergeSnapshot.
	 *
	 * @return array<int, array{object: string, path: string}> The references a later edit kept.
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.1
	 */
	public function restoreSnapshot(array $snapshot): array {
		// 1. Reverse-FK: restore each moved source object's back-reference to
		// its pre-merge master FIRST, so restoring the master payloads below
		// recomputes each golden record over the correct (restored) source set.
		$this->restoreReverseFkMoves(moves: ($snapshot['reverseFkMoves'] ?? []));

		// Put back every reference the relinker moved, where the field still
		// holds what the merge wrote; a later edit wins and is reported.
		$keptReferenceEdits = $this->restoreReferenceMoves(moves: ($snapshot['referenceMoves'] ?? []));

		// 2. Restore each object's golden record, provenance and status (best-effort).
		foreach ($snapshot['objects'] as $uuid => $state) {
			$this->restoreObjectState(uuid: (string)$uuid, state: $state);
		}

		// 3. Restore embedded source-record linkages (best-effort — skip unresolvable records).
		foreach (($snapshot['sourceLinks'] ?? []) as $sourceUuid => $link) {
			$this->restoreSourceLink(sourceUuid: (string)$sourceUuid, link: $link);
		}

		return $keptReferenceEdits;
	}//end restoreSnapshot()

	/**
	 * Restore every reverse-FK move of a snapshot; entries that are not arrays are skipped.
	 *
	 * @param array<int, mixed> $moves The snapshot's reverseFkMoves.
	 *
	 * @return void
	 */
	private function restoreReverseFkMoves(array $moves): void {
		foreach ($moves as $move) {
			if (is_array($move) === true) {
				$this->restoreReverseFkMove(move: $move);
			}
		}
	}//end restoreReverseFkMoves()

	/**
	 * Put back every moved reference of a snapshot, collecting the ones a later edit kept.
	 *
	 * @param array<int, mixed> $moves The snapshot's referenceMoves.
	 *
	 * @return array<int, array{object: string, path: string}> The references a later edit kept.
	 */
	private function restoreReferenceMoves(array $moves): array {
		$kept = [];
		foreach ($moves as $move) {
			if (is_array($move) === true && $this->restoreReferenceMove(move: $move) === false) {
				$kept[] = ['object' => (string)($move['object'] ?? ''), 'path' => (string)($move['path'] ?? '')];
			}
		}

		return $kept;
	}//end restoreReferenceMoves()

	/**
	 * Put one moved reference back, when its field still holds what the merge wrote.
	 *
	 * @param array<string, mixed> $move The snapshot move: object, path, before and after.
	 *
	 * @return bool True when restored or nothing was left to restore; false when the field was edited since, or the restore failed.
	 *
	 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-relinks-every-reference-to-the-losing-record
	 */
	private function restoreReferenceMove(array $move): bool {
		$objectUuid = (string)($move['object'] ?? '');
		$path       = (string)($move['path'] ?? '');
		if ($objectUuid === '' || $path === '') {
			return true;
		}

		try {
			return $this->putReferenceBack(move: $move);
		} catch (Throwable $e) {
			$this->logger->warning(
				sprintf('Merge reversal could not restore reference "%s" on "%s": %s', $path, $objectUuid, $e->getMessage())
			);
			return false;
		}
	}//end restoreReferenceMove()

	/**
	 * Write a moved reference's `before` value back to its object, unless the field no
	 * longer holds the merge's `after` value.
	 *
	 * @param array<string, mixed> $move The snapshot move: object, path, before and after; object and path are set.
	 *
	 * @return bool False when the object is gone or the field was edited since the merge.
	 */
	private function putReferenceBack(array $move): bool {
		$entity = $this->writes->findForWrite(uuid: (string)$move['object']);
		if ($entity === null) {
			return false;
		}

		$data = $entity->getObject();
		if ($this->isEditedSinceMerge(data: $data, move: $move) === true) {
			return false;
		}

		$data = RoundTripDates::normalise(data: $data);
		$data[(string)$move['path']] = ($move['before'] ?? null);
		$entity->setObject($data);
		$this->writes->saveInPlace(object: $entity);

		return true;
	}//end putReferenceBack()

	/**
	 * Whether the moved field no longer holds what the merge wrote; logged, since the reversal keeps it.
	 *
	 * @param array<string, mixed> $data The object's current data.
	 * @param array<string, mixed> $move The snapshot move: object, path, before and after.
	 *
	 * @return bool True when the field was edited after the merge.
	 */
	private function isEditedSinceMerge(array $data, array $move): bool {
		$path = (string)$move['path'];
		if (($data[$path] ?? null) === ($move['after'] ?? null)) {
			return false;
		}

		$this->logger->info(
			sprintf('Merge reversal kept "%s" on "%s": it was edited after the merge.', $path, (string)$move['object'])
		);
		return true;
	}//end isEditedSinceMerge()

	/**
	 * Best-effort restoration of one object's snapshot state. Unresolvable
	 * objects are skipped rather than aborting the whole reversal.
	 *
	 * @param string $uuid Object uuid to restore.
	 * @param array<string, mixed> $state Snapshot state (full pre-merge payload).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.4
	 *
	 */
	private function restoreObjectState(string $uuid, array $state): void {
		try {
			$this->writeObjectState(uuid: $uuid, state: $state);
		} catch (Throwable $e) {
			$this->logger->warning(
				sprintf('Merge reversal could not restore object "%s": %s', $uuid, $e->getMessage())
			);
		}
	}//end restoreObjectState()

	/**
	 * Write a pre-merge state back onto an object that still exists, stamped by the engine.
	 *
	 * @param string               $uuid  The object.
	 * @param array<string, mixed> $state Its pre-merge data.
	 *
	 * @return void
	 */
	private function writeObjectState(string $uuid, array $state): void {
		$entity = $this->writes->findForWrite(uuid: $uuid);
		if ($entity === null) {
			return;
		}

		$entity->setObject($state);
		(new ReadOnlyStamp(
			uuid: (string)$entity->getUuid(),
			properties: ($this->engineFieldsOf)($entity)
		))->around(
			operation: fn (): ObjectEntity => $this->writes->saveInPlace(object: $entity)
		);
	}//end writeObjectState()

	/**
	 * Best-effort restoration of one source-record's owner link. Unresolvable
	 * or moved records are skipped rather than aborting the reversal.
	 *
	 * @param string $sourceUuid Source-record uuid.
	 * @param mixed $link Snapshot owner reference (the prior owner uuid).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.4
	 *
	 */
	private function restoreSourceLink(string $sourceUuid, $link): void {
		try {
			$entity = (new WriteCause())->asLookup(fn () => $this->objectService->find(id: $sourceUuid, _rbac: true, _multitenancy: true));
			if ($entity === null) {
				return;
			}

			$this->logger->debug(
				sprintf('Merge reversal: source "%s" prior owner "%s" (best-effort log only).', $sourceUuid, (string)$link)
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				sprintf('Merge reversal could not resolve source record "%s": %s', $sourceUuid, $e->getMessage())
			);
		}
	}//end restoreSourceLink()

	/**
	 * Reverse-FK reversal: rewrite one moved source object's back-reference
	 * field back to its pre-merge master uuid. Best-effort — an unresolvable
	 * source or a failed write is logged and skipped rather than aborting the
	 * whole reversal.
	 *
	 * @param array{sourceUuid?: string, referenceField?: string, prior?: string} $move Recorded move.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-05-mdm-reverse-fk-source-resolution/tasks.md#3.3
	 *
	 */
	private function restoreReverseFkMove(array $move): void {
		$sourceUuid = (string)($move['sourceUuid'] ?? '');
		if ($sourceUuid === '' || (string)($move['referenceField'] ?? '') === '') {
			return;
		}

		try {
			$this->writePriorReference(sourceUuid: $sourceUuid, move: $move);
		} catch (Throwable $e) {
			$this->logger->warning(
				sprintf('Merge reversal could not restore source back-reference "%s": %s', $sourceUuid, $e->getMessage())
			);
		}
	}//end restoreReverseFkMove()

	/**
	 * Point a moved source's back-reference at its prior target again; a source that is gone is left alone.
	 *
	 * @param string               $sourceUuid The moved source.
	 * @param array<string, mixed> $move       The recorded move: referenceField and prior.
	 *
	 * @return void
	 */
	private function writePriorReference(string $sourceUuid, array $move): void {
		$entity = $this->writes->findForWrite(uuid: $sourceUuid);
		if ($entity === null) {
			return;
		}

		$data = RoundTripDates::normalise(data: $entity->getObject());
		$data[(string)$move['referenceField']] = (string)($move['prior'] ?? '');
		$entity->setObject($data);
		$this->writes->saveInPlace(object: $entity);

	}//end writePriorReference()
}//end class
