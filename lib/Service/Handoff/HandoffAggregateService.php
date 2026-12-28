<?php

/**
 * OpenRegister Handoff Aggregate Service
 *
 * Runs a declared aggregate handoff on real objects: reads the entry from the
 * source schema, resolves the provider of the target kind, lists the candidate
 * source objects, creates one target object per group (skipping a group whose
 * idempotency key the provider already holds) and saves each member's status.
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
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Exception\HandoffException;

/**
/**
 * Executes an aggregate handoff against the provider of its target kind.
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md#requirement-a-handoff-can-deliver-an-aggregate-of-objects-as-one-payload
 */
final class HandoffAggregateService {

	/**
	 * Constructor.
	 *
	 * @param HandoffObjectAccess $objects   Reads, writes and permission checks.
	 * @param HandoffProviders    $providers The semantic-type resolver and mapping evaluator.
	 * @param HandoffAggregateRun $run       The grouping and delivery core.
	 */
	public function __construct(
		private readonly HandoffObjectAccess $objects,
		private readonly HandoffProviders $providers,
		private readonly HandoffAggregateRun $run=new HandoffAggregateRun(),
	) {

	}//end __construct()

	/**
	 * Run the declared aggregate handoff of a source schema.
	 *
	 * @param string $register  The source register slug or id.
	 * @param string $schema    The source schema slug or id.
	 * @param string $handoffId The declared handoff entry id.
	 *
	 * @return list<array{idempotencyKey: string, memberIds: list<string>, status: string}> One result per group.
	 *
	 * @throws HandoffException When the entry is not declared or not an aggregate, or no provider takes its kind.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) HandoffAggregate::fromEntry is a pure parser of the block.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md#requirement-a-handoff-can-deliver-an-aggregate-of-objects-as-one-payload
	 */
	public function execute(string $register, string $schema, string $handoffId): array {
		$sourceSchema = $this->objects->schemaMapper->find(id: $schema);
		$entry        = $this->declaredEntry(schema: $sourceSchema, handoffId: $handoffId);
		$aggregate    = HandoffAggregate::fromEntry(entry: $entry);
		if ($aggregate === null) {
			throw new HandoffException(errorCode: HandoffException::NOT_DECLARED, message: 'The handoff declares no aggregate source.');
		}

		$kindUri  = (string) ($entry['targetSemanticType'] ?? '');
		$bindings = new HandoffBindings(providers: $this->providers);
		$provider = $bindings->resolveProvider(kindUri: $kindUri);
		$target   = null;
		if ($provider !== null) {
			$target = $this->providers->semanticTypeResolver->findRegisterForSchema(schema: $provider);
		}

		if ($provider === null || $target === null) {
			throw new HandoffException(errorCode: HandoffException::PROVIDER_UNAVAILABLE, message: 'No provider takes the handoff kind.');
		}

		$this->objects->permissionHandler->checkPermission(schema: $provider, action: 'create');
		$fieldMap = $bindings->bindingFieldMap(provider: $provider, kindUri: $kindUri);
		$sources  = $this->candidates(register: $register, schema: $schema, select: $aggregate->select);

		return $this->run->run(
			handoffId: $handoffId,
			entry: $entry,
			aggregate: $aggregate,
			objects: array_values($sources),
			deliver: fn (array $payload): bool => $this->deliver(
				payload: $payload,
				fieldMap: $fieldMap,
				register: $target,
				provider: $provider
			),
			writeStatus: function (string $memberId, array $set) use ($register, $schema, $sources): void {
				$this->objects->objectService->saveObject(
					object: array_merge($sources[$memberId], $set),
					options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema), uuid: $memberId)
				);
			}
		);
	}//end execute()

	/**
	 * The declared entry with this id.
	 *
	 * @param Schema $schema    The source schema.
	 * @param string $handoffId The entry id.
	 *
	 * @return array<string, mixed> The entry.
	 *
	 * @throws HandoffException When the schema declares no such entry.
	 */
	private function declaredEntry(Schema $schema, string $handoffId): array {
		$annotation = (($schema->getConfiguration() ?? [])['x-openregister-handoff'] ?? []);
		foreach ((array) $annotation as $entry) {
			if (is_array($entry) === true && ($entry['id'] ?? null) === $handoffId) {
				return $entry;
			}
		}

		throw new HandoffException(errorCode: HandoffException::NOT_DECLARED, message: 'Handoff not declared on this schema.');
	}//end declaredEntry()

	/**
	 * The candidate source objects, keyed by uuid, as the caller may read them.
	 *
	 * @param string               $register The source register.
	 * @param string               $schema   The source schema.
	 * @param array<string, mixed> $select   The aggregate's selection, passed on as filters.
	 *
	 * @return array<string, array<string, mixed>> Object data with its `id` set to the uuid.
	 */
	private function candidates(string $register, string $schema, array $select): array {
		$found = $this->objects->objectService->findAll(
			config: ['register' => $register, 'schema' => $schema, 'filters' => $select]
		);

		$objects = [];
		foreach ($found as $object) {
			if ($object instanceof ObjectEntity === false) {
				continue;
			}

			$uuid           = (string) $object->getUuid();
			$data           = $object->getObject();
			$data['id']     = $uuid;
			$objects[$uuid] = $data;
		}

		return $objects;
	}//end candidates()

	/**
	 * Create the group's target object, unless the provider already holds its idempotency key.
	 *
	 * @param array<string, mixed>  $payload  The group's payload (contract fields).
	 * @param array<string, string> $fieldMap The provider's contract-to-property binding.
	 * @param Register              $register The provider's register.
	 * @param Schema                $provider The provider schema.
	 *
	 * @return bool True once the provider holds the group.
	 */
	private function deliver(array $payload, array $fieldMap, Register $register, Schema $provider): bool {
		$data     = (new HandoffBindings(providers: $this->providers))->translateThroughBinding(fieldMap: $fieldMap, contractData: $payload);
		$keyField = ($fieldMap['idempotencyKey'] ?? 'idempotencyKey');
		$existing = $this->objects->objectService->findAll(
			config: [
				'register' => (string) $register->getId(),
				'schema'   => (string) $provider->getId(),
				'filters'  => [$keyField => $payload['idempotencyKey']],
				'limit'    => 1,
			]
		);
		if ($existing !== []) {
			return true;
		}

		$this->objects->objectService->saveObject(
			object: $data,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $provider))
		);

		return true;
	}//end deliver()
}//end class
