<?php

/**
 * OpenRegister ExampleSetCreate
 *
 * One new example-set row written, in draft when its data declares a draft.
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
 * @spec openspec/specs/example-sets/spec.md#requirement-a-second-install-writes-nothing-req-exs-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;

/**
 * Writes one new example-set row, applying a draft declaration in its data first.
 *
 * Split out of ExampleSetStore (phpmd CouplingBetweenObjects).
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-second-install-writes-nothing-req-exs-005
 */
final class ExampleSetCreate {
	/**
	 * Constructor.
	 *
	 * @param ExampleSetRowWrites $writes Creates the row.
	 */
	public function __construct(
		private readonly ExampleSetRowWrites $writes,
	) {
	}//end __construct()

	/**
	 * Write one row.
	 *
	 * A row whose data declares `@self: {status: "draft", owner: "<scope>:<reference>"}`
	 * is written in status draft for that scoped owner, as a saved portal form is. It
	 * may not also name an account owner: the two owners would contradict each other.
	 *
	 * @param RegisterSchemaRef    $table The register slug and the schema slug the row is written to.
	 * @param array<string, mixed> $data  The row.
	 * @param string|null          $owner The account that owns the row; null for the system.
	 *
	 * @return array{id: string, error: string} The new id, or '' with why the write failed.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-second-install-writes-nothing-req-exs-005
	 */
	public function create(RegisterSchemaRef $table, array $data, ?string $owner=null): array {
		$write = $this->draftedWrite(data: $data, owner: $owner);
		if ($write['error'] !== '') {
			return ['id' => '', 'error' => $write['error']];
		}

		$options = new ObjectSaveOptions(
			target: new ObjectFindTarget(register: $table->register, schema: $table->schema),
			actor: new SaveActor(owner: $write['owner'])
		);
		return $this->writes->create(write: new ExampleSetWrite(data: $write['data'], options: $options));
	}//end create()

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
