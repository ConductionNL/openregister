<?php

/**
 * TaskCreation — creates a VTODO task linked to an object.
 * Resolves the register and schema, looks up the object for the LINK label
 * and hands the draft to TaskService.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration\BuiltinProviders
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/pluggable-integration-registry/tasks.md#task-14
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration\BuiltinProviders;

use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Kernel\Contracts\LinkedTaskDraft;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\Schemas\SchemaRefInRegister;
use OCA\OpenRegister\Service\WriteCause;
use RuntimeException;

/**
 * Creates a task in the user's calendar, linked to an object.
 *
 * @spec openspec/changes/pluggable-integration-registry/tasks.md#task-14
 */
final class TaskCreation {
	/**
	 * Take the task, register, schema and object services.
	 *
	 * @param TasksProviderServices $services The task, register, schema and object services.
	 *
	 * @spec openspec/changes/pluggable-integration-registry/tasks.md#task-14
	 */
	public function __construct(
		private readonly TasksProviderServices $services,
	) {
	}//end __construct()

	/**
	 * Create a task in the user's calendar, linked to the object.
	 *
	 * @param ObjectRef           $ref     The owning object.
	 * @param array<string,mixed> $payload The task fields.
	 *
	 * @return array<string,mixed>
	 *
	 * @throws RuntimeException When the task service answers nothing.
	 *
	 * @spec openspec/changes/pluggable-integration-registry/tasks.md#task-14
	 */
	public function create(ObjectRef $ref, array $payload): array {
		// The schema is looked up inside the register first: a slug two apps
		// share names this register's schema.
		$register = $this->services->registerMapper->find(id: $ref->register);
		$table = new RegisterSchema(
			register: $register,
			schema: (new SchemaRefInRegister(schemas: $this->services->schemaMapper))->find(schemaRef: $ref->schema, register: $register)
		);
		$task = $this->services->taskService->createObjectTask(
			ref: new ObjectRef(register: $table->registerId(), schema: $table->schemaId(), id: $ref->id),
			draft: new LinkedTaskDraft(objectTitle: $this->objectTitle(table: $table, objectId: $ref->id), data: self::taskData(payload: $payload))
		);

		if ($task === null) {
			throw new RuntimeException('TaskService::createObjectTask returned null — calendar invalid or auth failure.');
		}

		return $task;
	}//end create()

	/**
	 * The object's name, for the task's link label; the uuid when the object cannot be found.
	 *
	 * Object lookup is best-effort — the LINK label is cosmetic. A missing
	 * object still allows the task to be created with a synthetic fallback
	 * title; the linked-entity scan finds it via the X-OPENREGISTER-OBJECT
	 * uuid regardless.
	 *
	 * @param RegisterSchema $table    The object's register and schema.
	 * @param string         $objectId The object uuid.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/pluggable-integration-registry/tasks.md#task-14
	 */
	private function objectTitle(RegisterSchema $table, string $objectId): string {
		$objectEntity = (new WriteCause())->asLookup(fn () => $this->services->objectService->find(
			id: $objectId,
			options: new ObjectFindOptions(register: $table->register, schema: $table->schema)
		));

		return $objectEntity?->getName() ?? $objectId;
	}//end objectTitle()

	/**
	 * The task fields the task service takes, with their defaults.
	 *
	 * @param array<string,mixed> $payload The caller's task fields.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/changes/pluggable-integration-registry/tasks.md#task-14
	 */
	private static function taskData(array $payload): array {
		$data = [
			'summary' => (string)($payload['summary'] ?? ''),
			'description' => (string)($payload['description'] ?? ''),
			'priority' => (int)($payload['priority'] ?? 0),
			'status' => (string)($payload['status'] ?? 'NEEDS-ACTION'),
		];
		if (isset($payload['due']) === true) {
			$data['due'] = (string)$payload['due'];
		}

		return $data;
	}//end taskData()
}//end class
