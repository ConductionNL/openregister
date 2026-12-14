<?php

/**
 * One updated or deleted event to hand to the background job.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterSchema;

/**
 * The event a write defers: what happened, the state the job hands to the
 * listeners, and where the object lives.
 *
 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md#requirement-an-update-or-delete-event-can-run-after-the-response-with-the-state-before-the-write
 */
final class DeferredChange {

	/**
	 * Constructor.
	 *
	 * @param string         $action 'updated' or 'deleted'.
	 * @param ObjectEntity   $kept   The state the job hands to the listeners as the old or deleted object.
	 * @param string         $uuid   The object's uuid.
	 * @param RegisterSchema $table  Its register and schema.
	 */
	public function __construct(
		public readonly string $action,
		public readonly ObjectEntity $kept,
		public readonly string $uuid,
		public readonly RegisterSchema $table,
	) {
	}//end __construct()

	/**
	 * The job argument, without the acting user, for the state kept under the snapshot id.
	 *
	 * @param int $snapshotId Where the state before the write is kept.
	 *
	 * @return array{uuid: string, registerId: int, schemaId: int, action: string, snapshot: int}
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md#requirement-an-update-or-delete-event-can-run-after-the-response-with-the-state-before-the-write
	 */
	public function argument(int $snapshotId): array {
		return [
			'uuid' => $this->uuid,
			'registerId' => (int)($this->table->register->getId() ?? 0),
			'schemaId' => (int)($this->table->schema->getId() ?? 0),
			'action' => $this->action,
			'snapshot' => $snapshotId,
		];
	}//end argument()
}//end class
