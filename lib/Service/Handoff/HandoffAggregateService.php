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

use OCA\OpenRegister\Exception\HandoffException;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Executes an aggregate handoff against the provider of its target kind.
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */
class HandoffAggregateService {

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
	 * @param HandoffAggregateRequest $request The source register, schema and handoff id.
	 *
	 * @return list<array{idempotencyKey: string, memberIds: list<string>, status: string}> One result per group.
	 *
	 * @throws HandoffException When the entry is not declared or not an aggregate, or no provider takes its kind.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 */
	public function execute(HandoffAggregateRequest $request): array {
		$entry     = $this->declaredEntry(request: $request);
		$aggregate = $this->aggregateOf(entry: $entry);
		$bindings  = new HandoffBindings(providers: $this->providers);
		$provider  = $this->provider(bindings: $bindings, kindUri: (string) ($entry['targetSemanticType'] ?? ''));

		$this->objects->permissionHandler->checkPermission(schema: $provider->schema, action: 'create');

		$port = new HandoffAggregateProviderPort(
			objects: $this->objects,
			request: $request,
			aggregate: $aggregate,
			provider: $provider,
			bindings: $bindings
		);

		return $this->run->run(aggregate: $aggregate, port: $port);
	}//end execute()

	/**
	 * The declared entry the request names.
	 *
	 * @param HandoffAggregateRequest $request The request.
	 *
	 * @return array<string, mixed> The entry.
	 *
	 * @throws HandoffException When the schema does not exist or declares no such entry.
	 */
	private function declaredEntry(HandoffAggregateRequest $request): array {
		try {
			$schema = $this->objects->schemaMapper->find(id: $request->schema);
		} catch (DoesNotExistException) {
			throw new HandoffException(errorCode: HandoffException::NOT_DECLARED, message: 'Schema not found.');
		}

		$annotation = (($schema->getConfiguration() ?? [])['x-openregister-handoff'] ?? []);
		foreach ((array) $annotation as $entry) {
			if (is_array($entry) === true && ($entry['id'] ?? null) === $request->handoffId) {
				return $entry;
			}
		}

		throw new HandoffException(errorCode: HandoffException::NOT_DECLARED, message: 'Handoff not declared on this schema.');
	}//end declaredEntry()

	/**
	 * The entry's aggregate block.
	 *
	 * @param array<string, mixed> $entry The entry.
	 *
	 * @return HandoffAggregate The block.
	 *
	 * @throws HandoffException When the entry declares no aggregate.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) HandoffAggregate::fromEntry is a pure parser of the block.
	 */
	private function aggregateOf(array $entry): HandoffAggregate {
		$aggregate = HandoffAggregate::fromEntry(entry: $entry);
		if ($aggregate === null) {
			throw new HandoffException(errorCode: HandoffException::NOT_DECLARED, message: 'The handoff declares no aggregate source.');
		}

		return $aggregate;
	}//end aggregateOf()

	/**
	 * The provider of the kind, with its register and binding.
	 *
	 * @param HandoffBindings $bindings The binding helper.
	 * @param string          $kindUri  The target kind.
	 *
	 * @return HandoffAggregateProvider The provider.
	 *
	 * @throws HandoffException When no provider with a register takes the kind.
	 */
	private function provider(HandoffBindings $bindings, string $kindUri): HandoffAggregateProvider {
		$schema   = $bindings->resolveProvider(kindUri: $kindUri);
		$register = null;
		if ($schema !== null) {
			$register = $this->providers->semanticTypeResolver->findRegisterForSchema(schema: $schema);
		}

		if ($schema === null || $register === null) {
			throw new HandoffException(errorCode: HandoffException::PROVIDER_UNAVAILABLE, message: 'No provider takes the handoff kind.');
		}

		$fieldMap = $bindings->bindingFieldMap(provider: $schema, kindUri: $kindUri);

		return new HandoffAggregateProvider(schema: $schema, register: $register, fieldMap: $fieldMap);
	}//end provider()
}//end class
