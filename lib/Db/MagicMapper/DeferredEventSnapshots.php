<?php

/**
 * The stored state an object had before a write whose event runs in a background job.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Db
 * @package   OCA\OpenRegister\Db\MagicMapper
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md#requirement-an-update-or-delete-event-can-run-after-the-response-with-the-state-before-the-write
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Keeps an object's state from before a write until the deferred event job reads it.
 *
 * An update event carries the old object and a delete event the object that is
 * gone, but a deferred job re-reads by uuid and so only sees the state after the
 * write, and Nextcloud caps a job argument at 4,000 bytes. The old state is kept
 * here instead, written on the same connection as the write so a rolled-back
 * write keeps no row, and the job takes it (read and delete) when it runs.
 *
 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md#requirement-an-update-or-delete-event-can-run-after-the-response-with-the-state-before-the-write
 */
class DeferredEventSnapshots {

	/**
	 * The table, without the instance prefix.
	 */
	public const TABLE = 'openregister_event_snapshots';

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db The database connection the write uses.
	 */
	public function __construct(
		private readonly IDBConnection $db,
	) {
	}//end __construct()

	/**
	 * Whether the table exists, asked once per process.
	 *
	 * A failed insert aborts a PostgreSQL transaction, so a write must not try
	 * one into a table a pending migration has not created yet.
	 *
	 * @var bool|null
	 */
	private static ?bool $available = null;

	/**
	 * Whether snapshots can be kept on this instance.
	 *
	 * @return bool True when the table exists.
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md#requirement-an-update-or-delete-event-can-run-after-the-response-with-the-state-before-the-write
	 */
	public function available(): bool {
		if (self::$available === null) {
			self::$available = $this->db->tableExists(self::TABLE);
		}

		return self::$available;
	}//end available()

	/**
	 * Forget the cached table check (tests, and after the migration created it).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md#requirement-an-update-or-delete-event-can-run-after-the-response-with-the-state-before-the-write
	 */
	public static function resetAvailability(): void {
		self::$available = null;
	}//end resetAvailability()

	/**
	 * Keep an object's state and answer the row id the job will ask for.
	 *
	 * @param ObjectEntity $object The object as it was before the write.
	 *
	 * @return int The snapshot id.
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md#requirement-an-update-or-delete-event-can-run-after-the-response-with-the-state-before-the-write
	 */
	public function keep(ObjectEntity $object): int {
		$qb = $this->db->getQueryBuilder();
		$qb->insert(self::TABLE)
			->values(
				[
					'object_uuid' => $qb->createNamedParameter((string)$object->getUuid()),
					'payload' => $qb->createNamedParameter(json_encode(self::payloadOf(object: $object), JSON_THROW_ON_ERROR)),
					'created' => $qb->createNamedParameter(
						(new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s')
					),
				]
			);
		$qb->executeStatement();

		return $qb->getLastInsertId();
	}//end keep()

	/**
	 * Read a kept state and delete it, so each snapshot is used once.
	 *
	 * @param int $snapshotId The id keep() answered.
	 *
	 * @return ObjectEntity|null The object as it was, or null when no such snapshot is kept.
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md#requirement-an-update-or-delete-event-can-run-after-the-response-with-the-state-before-the-write
	 */
	public function take(int $snapshotId): ObjectEntity|null {
		if ($snapshotId <= 0) {
			return null;
		}

		$payload = $this->readPayload(snapshotId: $snapshotId);
		$this->forget(snapshotId: $snapshotId);
		$decoded = self::decodedPayload(payload: $payload);
		if ($decoded === null) {
			return null;
		}

		return self::objectOf(payload: $decoded);
	}//end take()

	/**
	 * The stored payload of one snapshot, or false when none is kept.
	 *
	 * @param int $snapshotId The snapshot id.
	 *
	 * @return mixed The payload column.
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md#requirement-an-update-or-delete-event-can-run-after-the-response-with-the-state-before-the-write
	 */
	private function readPayload(int $snapshotId): mixed {
		$qb = $this->db->getQueryBuilder();
		$qb->select('payload')
			->from(self::TABLE)
			->where($qb->expr()->eq('id', $qb->createNamedParameter($snapshotId, IQueryBuilder::PARAM_INT)));
		$result  = $qb->executeQuery();
		$payload = $result->fetchOne();
		$result->closeCursor();

		return $payload;
	}//end readPayload()

	/**
	 * Delete one snapshot, so it is used once.
	 *
	 * @param int $snapshotId The snapshot id.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md#requirement-an-update-or-delete-event-can-run-after-the-response-with-the-state-before-the-write
	 */
	private function forget(int $snapshotId): void {
		$delete = $this->db->getQueryBuilder();
		$delete->delete(self::TABLE)
			->where($delete->expr()->eq('id', $delete->createNamedParameter($snapshotId, IQueryBuilder::PARAM_INT)));
		$delete->executeStatement();
	}//end forget()

	/**
	 * A stored payload decoded to the object's state, or null when it is empty or not a JSON object.
	 *
	 * @param mixed $payload The payload column.
	 *
	 * @return array<string, mixed>|null The decoded state.
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md#requirement-an-update-or-delete-event-can-run-after-the-response-with-the-state-before-the-write
	 */
	private static function decodedPayload(mixed $payload): ?array {
		if (is_string($payload) === false || $payload === '') {
			return null;
		}

		$decoded = json_decode($payload, true);
		if (is_array($decoded) === false) {
			return null;
		}

		return $decoded;
	}//end decodedPayload()

	/**
	 * The stored form of an object: its row id, uuid, metadata and data, kept apart.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return array{id: int|null, uuid: string|null, self: array<string, mixed>, object: array<string, mixed>}
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md#requirement-an-update-or-delete-event-can-run-after-the-response-with-the-state-before-the-write
	 */
	public static function payloadOf(ObjectEntity $object): array {
		$self = $object->getObjectArray();
		// `id` in the metadata is the uuid; the row id travels on its own.
		unset($self['id']);

		$id = $object->getId();
		if ($id !== null) {
			$id = (int)$id;
		}

		return [
			'id' => $id,
			'uuid' => $object->getUuid(),
			'self' => $self,
			'object' => ($object->getObject()),
		];
	}//end payloadOf()

	/**
	 * Rebuild an object from its stored form.
	 *
	 * @param array<string, mixed> $payload What payloadOf() gave.
	 *
	 * @return ObjectEntity
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md#requirement-an-update-or-delete-event-can-run-after-the-response-with-the-state-before-the-write
	 */
	public static function objectOf(array $payload): ObjectEntity {
		$object = self::hydratedFrom(self: ($payload['self'] ?? []));

		$data = ($payload['object'] ?? []);
		if (is_array($data) === false) {
			$data = [];
		}

		$object->setObject($data);
		self::restoreKeys(object: $object, payload: $payload);

		return $object;
	}//end objectOf()

	/**
	 * A new object hydrated from a stored metadata block, without its row id.
	 *
	 * @param mixed $self The stored `self` block; anything but an array leaves the object empty.
	 *
	 * @return ObjectEntity
	 */
	private static function hydratedFrom(mixed $self): ObjectEntity {
		$object = new ObjectEntity();
		if (is_array($self) === true) {
			unset($self['id']);
			$object->hydrate(object: $self);
		}

		return $object;
	}//end hydratedFrom()

	/**
	 * Put the stored uuid and row id back on a rebuilt object, when they have the right type.
	 *
	 * @param ObjectEntity         $object  The rebuilt object.
	 * @param array<string, mixed> $payload What payloadOf() gave.
	 *
	 * @return void
	 */
	private static function restoreKeys(ObjectEntity $object, array $payload): void {
		if (is_string($payload['uuid'] ?? null) === true) {
			$object->setUuid($payload['uuid']);
		}

		if (is_int($payload['id'] ?? null) === true) {
			$object->setId($payload['id']);
		}
	}//end restoreKeys()
}//end class
