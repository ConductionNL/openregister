<?php

/**
 * OpenRegister Example Set Row Changes
 *
 * Reads, creates, updates and deletes the rows of the example-set loader.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-check-validates-every-object-against-its-real-schema-without-writing-req-exs-004
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;


/**
 * Reads, creates, updates and deletes the rows of the example-set loader.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-check-validates-every-object-against-its-real-schema-without-writing-req-exs-004
 */
class ExampleSetRowChanges {
	/**
	 * Reads rows.
	 *
	 * @var ExampleSetRowReads
	 */
	public readonly ExampleSetRowReads $reads;

	/**
	 * Creates rows, drafts included.
	 *
	 * @var ExampleSetDraftedCreate
	 */
	private readonly ExampleSetDraftedCreate $creates;

	/**
	 * Updates rows.
	 *
	 * @var ExampleSetRowUpdates
	 */
	private readonly ExampleSetRowUpdates $updates;

	/**
	 * Deletes rows.
	 *
	 * @var ExampleSetRowDeletes
	 */
	private readonly ExampleSetRowDeletes $deletes;

	/**
	 * Constructor.
	 *
	 * @param \Closure                $service Gives the object service, or null when it cannot be built.
	 * @param ExampleSetStoreWiring   $wiring  The container and the logger.
	 *
	 * @return void
	 */
	public function __construct(\Closure $service, ExampleSetStoreWiring $wiring) {
		$this->reads   = new ExampleSetRowReads(objectService: $service, logger: $wiring->logger);
		$writes        = new ExampleSetRowWrites(objectService: $service);
		$this->creates = new ExampleSetDraftedCreate(writes: $writes);
		$this->updates = new ExampleSetRowUpdates(writes: $writes, container: $wiring->container);
		$this->deletes = new ExampleSetRowDeletes(reads: $this->reads, logger: $wiring->logger);
	}//end __construct()

	/**
	 * Write one row.
	 *
	 * @param string               $register The register slug.
	 * @param string               $schema   The schema slug.
	 * @param array<string, mixed> $data     The row.
	 * @param string|null          $owner    The account that owns the row; null for the system.
	 *
	 * @return array{id: string, error: string} The new id, or '' with why the write failed.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-second-install-writes-nothing-req-exs-005
	 */
	public function create(string $register, string $schema, array $data, ?string $owner=null): array {
		return $this->creates->create(register: $register, schema: $schema, data: $data, owner: $owner);
	}//end create()

	/**
	 * Save an existing row with new data; '' when saved, otherwise why not.
	 *
	 * @param \OCA\OpenRegister\Kernel\Contracts\ObjectRef $ref  The row.
	 * @param array<string, mixed>                           $data The whole row as it should be stored.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-second-install-writes-nothing-req-exs-005
	 */
	public function update(\OCA\OpenRegister\Kernel\Contracts\ObjectRef $ref, array $data): string {
		return $this->updates->update(ref: $ref, data: $data);
	}//end update()

	/**
	 * Delete a recorded row.
	 *
	 * @param \OCA\OpenRegister\Kernel\Contracts\ObjectRef $ref The row.
	 *
	 * @return string '' when deleted, otherwise why not.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-second-install-writes-nothing-req-exs-005
	 */
	public function deleteRecorded(\OCA\OpenRegister\Kernel\Contracts\ObjectRef $ref): string {
		return $this->deletes->deleteRecorded(ref: $ref);
	}//end deleteRecorded()
}//end class
