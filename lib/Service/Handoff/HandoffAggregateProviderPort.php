<?php

/**
 * OpenRegister Handoff Aggregate Provider Port
 *
 * The port of an aggregate run on real objects: lists the source objects the
 * caller may read, creates one target object per group at the provider unless it
 * already holds the group's idempotency key, and saves each member's status.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Handoff
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Handoff;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Reads the source objects and writes to the provider for one aggregate run.
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */
final class HandoffAggregateProviderPort implements HandoffAggregatePort {

	/**
	 * The source objects read by {@see candidates()}, keyed by uuid.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $sources = [];

	/**
	 * Constructor.
	 *
	 * @param HandoffObjectAccess      $objects   Reads, writes and permission checks.
	 * @param HandoffAggregateRequest  $request   The source register, schema and handoff id.
	 * @param HandoffAggregate         $aggregate The aggregate block.
	 * @param HandoffAggregateProvider $provider  The provider and its binding.
	 * @param HandoffBindings          $bindings  Translates contract fields onto provider properties.
	 */
	public function __construct(
		private readonly HandoffObjectAccess $objects,
		private readonly HandoffAggregateRequest $request,
		private readonly HandoffAggregate $aggregate,
		private readonly HandoffAggregateProvider $provider,
		private readonly HandoffBindings $bindings,
	) {

	}//end __construct()

	/**
	 * The source objects the caller may read that match the selection.
	 *
	 * @return list<array<string, mixed>> Object data with its `id` set to the uuid.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 */
	#[\Override]
	public function candidates(): array {
		$found = $this->objects->objectService->findAll(
			config: ['register' => $this->request->register, 'schema' => $this->request->schema, 'filters' => $this->aggregate->select]
		);

		$this->sources = [];
		foreach ($found as $object) {
			if ($object instanceof ObjectEntity === true) {
				$uuid = (string) $object->getUuid();
				$this->sources[$uuid] = array_merge($object->getObject(), ['id' => $uuid]);
			}
		}

		return array_values($this->sources);
	}//end candidates()

	/**
	 * Create the group's target object, unless the provider already holds its idempotency key.
	 *
	 * @param array<string, mixed> $payload The group's payload (contract fields).
	 *
	 * @return bool True once the provider holds the group.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 */
	#[\Override]
	public function deliver(array $payload): bool {
		if ($this->holds(key: (string) $payload['idempotencyKey']) === true) {
			return true;
		}

		$this->objects->objectService->saveObject(
			object: $this->bindings->translateThroughBinding(fieldMap: $this->provider->fieldMap, contractData: $payload),
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $this->provider->register, schema: $this->provider->schema))
		);

		return true;
	}//end deliver()

	/**
	 * Write a status onto one source object.
	 *
	 * @param string                $memberId The member's uuid.
	 * @param array<string, string> $set      `{statusField: status}`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 */
	#[\Override]
	public function saveStatus(string $memberId, array $set): void {
		$this->objects->objectService->saveObject(
			object: array_merge(($this->sources[$memberId] ?? []), $set),
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $this->request->register, schema: $this->request->schema),
				uuid: $memberId
			)
		);
	}//end saveStatus()

	/**
	 * Whether the provider already holds a target with this idempotency key.
	 *
	 * @param string $key The idempotency key.
	 *
	 * @return bool True when one exists.
	 */
	private function holds(string $key): bool {
		$keyField = ($this->provider->fieldMap['idempotencyKey'] ?? 'idempotencyKey');
		$existing = $this->objects->objectService->findAll(
			config: [
				'register' => (string) $this->provider->register->getId(),
				'schema'   => (string) $this->provider->schema->getId(),
				'filters'  => [$keyField => $key],
				'limit'    => 1,
			]
		);

		return $existing !== [];
	}//end holds()
}//end class
