<?php

/**
 * DsarErasureStep - erases one matched object for a data subject
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/gdpr-data-subject-rights/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Archival\ArchivalRetentionGuard;
use OCP\AppFramework\Db\DoesNotExistException;
use Psr\Log\LoggerInterface;

/**
 * Loads one matched object and erases it, or withholds it under an archival obligation.
 */
class DsarErasureStep {

	/**
	 * Constructor.
	 *
	 * @param DsarStores             $stores        The object reader and writer.
	 * @param ArchivalRetentionGuard $archivalGuard Refuses erasure of a legally retained record.
	 * @param LoggerInterface        $logger        Logger.
	 */
	public function __construct(
		private readonly DsarStores $stores,
		private readonly ArchivalRetentionGuard $archivalGuard,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Erase one matched object, or record why it was not erased.
	 *
	 * EVERY ENTRY LANDS IN EXACTLY ONE BUCKET of `$summary`: `erased`, `failed`
	 * or `withheld`. An entry that reached none of them would be a match the
	 * caller is never told about.
	 *
	 * @param array<string, mixed> $entry The deduped match (object_id / object_uuid).
	 * @param DsarErasureRun       $run   The run: stamp, activity and buckets.
	 *
	 * @return void
	 */
	public function eraseOneEntry(array $entry, DsarErasureRun $run): void {
		$object = $this->loadObjectByEntry(entry: $entry);
		if ($object === null) {
			$this->failUnloadable(entry: $entry, run: $run);
			return;
		}

		if ($this->withholdArchival(object: $object, run: $run) === true) {
			return;
		}

		$error = $this->softDelete(object: $object, run: $run);
		if ($error !== null) {
			$run->fail(entry: $entry, error: $error);
			$this->logSoftDeleteFailure(entry: $entry, error: $error);
		}
	}//end eraseOneEntry()

	/**
	 * Record a matched object that could not be loaded as a failure.
	 *
	 * BUG-SVC-2: a matched object we cannot load was NOT erased — record it as
	 * a failure rather than silently skipping it.
	 *
	 * @param array<string, mixed> $entry The deduped match (object_id / object_uuid).
	 * @param DsarErasureRun       $run   The run: stamp, activity and buckets.
	 *
	 * @return void
	 */
	private function failUnloadable(array $entry, DsarErasureRun $run): void {
		$run->fail(entry: $entry, error: 'Object could not be loaded for erasure');
		$this->logger->warning(
			message: '[DSAR] Matched object could not be loaded during vergetelheid',
			context: self::logReference(entry: $entry)
		);
	}//end failUnloadable()

	/**
	 * Withhold an object held under an archival obligation.
	 *
	 * RETENTION WINS OVER ERASURE. Vergetelheid is art-17, and art-17(3)(b)
	 * stands down for processing the law requires: an archival record is
	 * kept, the refusal is recorded, and it travels back in `withheld` so
	 * the officer answering the data subject can name it. The refusal is
	 * per row, so every non-archival match in the same request is still
	 * erased.
	 *
	 * @param ObjectEntity   $object The loaded object.
	 * @param DsarErasureRun $run    The run: stamp, activity and buckets.
	 *
	 * @return bool True when the object is withheld and must not be erased.
	 */
	private function withholdArchival(ObjectEntity $object, DsarErasureRun $run): bool {
		$refusal = $this->archivalGuard->erasureRefusal(object: $object);
		if ($refusal === null) {
			return false;
		}

		$run->withheld[] = $refusal;
		return true;
	}//end withholdArchival()

	/**
	 * Stamp and soft-delete one object, recording it as erased.
	 *
	 * @param ObjectEntity   $object The loaded object.
	 * @param DsarErasureRun $run    The run: stamp, activity and buckets.
	 *
	 * @return string|null Why the update failed, or null when the object was erased.
	 */
	private function softDelete(ObjectEntity $object, DsarErasureRun $run): ?string {
		$run->stamp(object: $object);

		try {
			$this->stores->writer->update(object: $object);
			$run->erased[] = [
				'uuid' => $object->getUuid(),
				'register' => $object->getRegister(),
				'schema' => $object->getSchema(),
			];
			return null;
		} catch (\Throwable $e) {
			return $e->getMessage();
		}
	}//end softDelete()

	/**
	 * Log a soft-delete that failed.
	 *
	 * @param array<string, mixed> $entry The deduped match (object_id / object_uuid).
	 * @param string               $error Why the update failed.
	 *
	 * @return void
	 */
	private function logSoftDeleteFailure(array $entry, string $error): void {
		$this->logger->warning(
			message: '[DSAR] Soft-delete failed during vergetelheid',
			context: self::logReference(entry: $entry) + ['error' => $error]
		);
	}//end logSoftDeleteFailure()

	/**
	 * The part of a match a log line may carry: the object's id and uuid, never the personal data found in it.
	 *
	 * @param array<string, mixed> $entry The deduped match.
	 *
	 * @return array{objectId: int, objectUuid: string}
	 *
	 * @spec openspec/specs/production-observability/spec.md#scenario-sensitive-data-exclusion-from-logs
	 */
	private static function logReference(array $entry): array {
		return [
			'objectId' => (int)($entry['object_id'] ?? 0),
			'objectUuid' => (string)($entry['object_uuid'] ?? ''),
		];
	}//end logReference()

	/**
	 * Load the owning ObjectEntity for a deduplicated hit entry.
	 *
	 * Uses uuid lookup when the relation row carries one (deterministic
	 * across magic-tables), otherwise falls back to the int id (best
	 * effort, may collide on the legacy schema).
	 *
	 * @param array{object_id: int, object_uuid: string} $entry Dedup entry.
	 *
	 * @return ObjectEntity|null
	 */
	public function loadObjectByEntry(array $entry): ?ObjectEntity {
		$identifier = self::entryIdentifier(entry: $entry);
		if ($identifier === 0 || $identifier === '') {
			return null;
		}

		return $this->findUnscoped(identifier: $identifier);
	}//end loadObjectByEntry()

	/**
	 * The identifier a matched object is loaded by: its uuid, else its id.
	 *
	 * @param array{object_id: int, object_uuid: string} $entry The matched object.
	 *
	 * @return int|string
	 */
	private static function entryIdentifier(array $entry): int|string {
		$identifier = $entry['object_id'];
		if ($entry['object_uuid'] !== '') {
			$identifier = $entry['object_uuid'];
		}

		return $identifier;
	}//end entryIdentifier()

	/**
	 * Load an object outside RBAC and tenancy; null when it is gone or fails to load.
	 *
	 * @param int|string $identifier The uuid or id.
	 *
	 * @return ObjectEntity|null
	 */
	private function findUnscoped(int|string $identifier): ?ObjectEntity {
		try {
			return $this->stores->objects->findUnscoped(identifier: $identifier);
		} catch (DoesNotExistException $e) {
			return null;
		} catch (\Throwable $e) {
			$this->logLoadFailure(identifier: $identifier, error: $e);
			return null;
		}
	}//end findUnscoped()

	/**
	 * Log a matched object that failed to load.
	 *
	 * @param int|string $identifier The uuid or id.
	 * @param \Throwable $error      Why it failed.
	 *
	 * @return void
	 */
	private function logLoadFailure(int|string $identifier, \Throwable $error): void {
		$this->logger->debug(
			message: '[DSAR] Failed to load object',
			context: ['identifier' => $identifier, 'error' => $error->getMessage()]
		);
	}//end logLoadFailure()
}//end class
