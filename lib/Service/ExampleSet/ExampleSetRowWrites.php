<?php

/**
 * OpenRegister ExampleSetRowWrites
 *
 * Creates the rows an example set writes, as the system.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/example-sets/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use Closure;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;
use Throwable;

/**
 * ExampleSetRowWrites
 *
 * Creates the rows an example set writes, as the system.
 *
 * @spec openspec/specs/example-sets/spec.md
 */
class ExampleSetRowWrites {


	/**
	 * Constructor.
	 *
	 * @param Closure            $objectService Answers the ObjectOperationsInterface, or null when it is not there.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly Closure $objectService,
	) {
	}//end __construct()

	/**
	 * The object service, or null when it is not there.
	 *
	 * @return ObjectOperationsInterface|null
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public function objects(): ?ObjectOperationsInterface {
		return ($this->objectService)();
	}//end objects()
	/**
	 * Write one row.
	 *
	 * @param ExampleSetWrite $write The row and its save options.
	 *
	 * @return array{id: string, error: string} The new id, or '' with why the write failed.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-second-install-writes-nothing-req-exs-005
	 */
	public function create(ExampleSetWrite $write): array {
		$service = ($this->objectService)();
		if ($service === null) {
			return ['id' => '', 'error' => 'OpenRegister\'s object service is not available'];
		}

		return $this->createAsSystem(service: $service, write: $write);
	}//end create()

	/**
	 * Save a new object as the system and answer its id, or why it was not written.
	 *
	 * @param ObjectOperationsInterface $service The object service.
	 * @param ExampleSetWrite           $write   The data and the save options.
	 *
	 * @return array{id: string, error: string}
	 */
	private function createAsSystem(ObjectOperationsInterface $service, ExampleSetWrite $write): array {
		try {
			$saved = $this->saveAsSystem(service: $service, write: $write);
		} catch (Throwable $e) {
			return ['id' => '', 'error' => $e->getMessage()];
		}

		return $this->createdId(saved: $saved);
	}//end createAsSystem()

	/**
	 * Save an object as the system, with RBAC and multitenancy off.
	 *
	 * @param ObjectOperationsInterface $service The object service.
	 * @param ExampleSetWrite           $write   The data and the save options.
	 *
	 * @return mixed The saved object.
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public function saveAsSystem(ObjectOperationsInterface $service, ExampleSetWrite $write): mixed {
		return $service->runAsSystem(
			fn () => $service->saveObject(object: $write->data, options: $write->options, _rbac: false, _multitenancy: false)
		);
	}//end saveAsSystem()

	/**
	 * The id of a written row, or why the write counts as failed.
	 *
	 * @param mixed $saved What the save handed back.
	 *
	 * @return array{id: string, error: string}
	 */
	private function createdId(mixed $saved): array {
		$shape = new ExampleSetRowValues();
		$id = $shape->idOf(row: (array) $shape->plain(row: $saved));
		if ($id === '') {
			return ['id' => '', 'error' => 'OpenRegister answered the write without an id'];
		}

		return ['id' => $id, 'error' => ''];
	}//end createdId()

	/**
	 * Write one row.
	 *
	 * A row whose data declares `@self: {status: "draft", owner: "<scope>:<reference>"}`
	 * is written in status draft for that scoped owner, as a saved portal form is. It
	 * may not also name an account owner: the two owners would contradict each other.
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
	public function createRow(string $register, string $schema, array $data, ?string $owner=null): array {
		$write = $this->draftedWrite(data: $data, owner: $owner);
		if ($write['error'] !== '') {
			return ['id' => '', 'error' => $write['error']];
		}

		$options = new ObjectSaveOptions(
			target: new ObjectFindTarget(register: $register, schema: $schema),
			actor: new SaveActor(owner: $write['owner'])
		);
		return $this->create(write: new ExampleSetWrite(data: $write['data'], options: $options));
	}//end createRow()

	/**
	 * The data and owner a write sends once a draft declaration is applied, or why the row may not be written.
	 *
	 * @param array<string, mixed> $data  The row.
	 * @param string|null          $owner The account that owns the row; null for the system.
	 *
	 * @return array{data: array<string, mixed>, owner: string|null, error: string}
	 */
	private function draftedWrite(array $data, ?string $owner): array {
		$draft = (new ExampleSetDraft())->split(data: $data);
		if ($draft['refusal'] !== '') {
			return ['data' => [], 'owner' => null, 'error' => $draft['refusal']];
		}

		if ($draft['owner'] === null) {
			return ['data' => $draft['data'], 'owner' => $owner, 'error' => ''];
		}

		if ($owner !== null) {
			return ['data' => [], 'owner' => null, 'error' => 'a draft names its own owner; it may not also name an owner from the cast'];
		}

		$data          = $draft['data'];
		$data['@self'] = ['status' => ObjectEntity::STATUS_DRAFT];
		return ['data' => $data, 'owner' => $draft['owner']->value(), 'error' => ''];
	}//end draftedWrite()
}//end class
