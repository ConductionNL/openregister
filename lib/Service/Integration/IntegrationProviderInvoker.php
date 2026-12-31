<?php

/**
 * OpenRegister IntegrationProviderInvoker
 *
 * Calls an integration provider operation in whichever form the provider implements.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration;

use OCA\OpenRegister\Exception\NotImplementedException;
use OCA\OpenRegister\Kernel\Compat\ImplementationForm;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;

/**
 * Runs an integration provider's operations, written in either published form.
 *
 * The released form takes the register, schema and object id as strings
 * where the current form takes one ObjectRef; the remaining arguments are
 * the same in both.
 *
 * @spec openspec/specs/integration-registry/spec.md
 */
final class IntegrationProviderInvoker {

	/**
	 * Constructor
	 *
	 * @param ImplementationForm $form Tells the two forms apart.
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	public function __construct(
		private readonly ImplementationForm $form=new ImplementationForm(),
	) {
	}//end __construct()

	/**
	 * List the linked things for one object.
	 *
	 * @param IntegrationProvider $provider The provider.
	 * @param ObjectRef           $ref      The owning object.
	 * @param array<string,mixed> $filters  Optional list filters.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @throws NotImplementedException When the provider declares no list().
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	public function list(IntegrationProvider $provider, ObjectRef $ref, array $filters=[]): array {
		return $this->call(target: [$provider, 'list'], arguments: [$ref, $filters]);
	}//end list()

	/**
	 * Get a single linked thing.
	 *
	 * @param IntegrationProvider $provider The provider.
	 * @param ObjectRef           $ref      The owning object.
	 * @param string              $entityId Linked-thing id.
	 *
	 * @return array<string,mixed>
	 *
	 * @throws NotImplementedException When the provider declares no get().
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	public function get(IntegrationProvider $provider, ObjectRef $ref, string $entityId): array {
		return $this->call(target: [$provider, 'get'], arguments: [$ref, $entityId]);
	}//end get()

	/**
	 * Create / attach a linked thing.
	 *
	 * @param IntegrationProvider $provider The provider.
	 * @param ObjectRef           $ref      The owning object.
	 * @param array<string,mixed> $payload  New linked-thing fields.
	 *
	 * @return array<string,mixed>
	 *
	 * @throws NotImplementedException When the provider declares no create().
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	public function create(IntegrationProvider $provider, ObjectRef $ref, array $payload): array {
		return $this->call(target: [$provider, 'create'], arguments: [$ref, $payload]);
	}//end create()

	/**
	 * Update a linked thing.
	 *
	 * @param IntegrationProvider $provider The provider.
	 * @param ObjectRef           $ref      The owning object.
	 * @param string              $entityId Linked-thing id.
	 * @param array<string,mixed> $payload  Update payload.
	 *
	 * @return array<string,mixed>
	 *
	 * @throws NotImplementedException When the provider declares no update().
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	public function update(IntegrationProvider $provider, ObjectRef $ref, string $entityId, array $payload): array {
		return $this->call(target: [$provider, 'update'], arguments: [$ref, $entityId, $payload]);
	}//end update()

	/**
	 * Delete / unlink a linked thing.
	 *
	 * @param IntegrationProvider $provider The provider.
	 * @param ObjectRef           $ref      The owning object.
	 * @param string              $entityId Linked-thing id.
	 *
	 * @return void
	 *
	 * @throws NotImplementedException When the provider declares no delete().
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	public function delete(IntegrationProvider $provider, ObjectRef $ref, string $entityId): void {
		$this->call(target: [$provider, 'delete'], arguments: [$ref, $entityId]);
	}//end delete()

	/**
	 * Call one operation in the form the provider declares it.
	 *
	 * @param array{0: IntegrationProvider, 1: string} $target    The provider and the operation: `list`, `get`, `create`, `update` or `delete`.
	 * @param array{0: ObjectRef, 1: mixed, 2?: mixed}  $arguments The owning object, then the operation's own arguments.
	 *
	 * @return mixed What the provider returned.
	 *
	 * @throws NotImplementedException When the provider does not declare the operation.
	 */
	private function call(array $target, array $arguments): mixed {
		[$provider, $operation] = $target;
		$this->assertDeclared(provider: $provider, operation: $operation);

		$method = [$provider, $operation];
		if ($this->takesRef(provider: $provider, method: $method) === true) {
			return $method(...$arguments);
		}

		$ref = $arguments[0];

		return $method((string)$ref->register, (string)$ref->schema, $ref->id, ...array_slice($arguments, 1));
	}//end call()

	/**
	 * Refuse an operation the provider does not declare.
	 *
	 * @param IntegrationProvider $provider  The provider.
	 * @param string              $operation The operation name.
	 *
	 * @return void
	 *
	 * @throws NotImplementedException When the provider does not declare the operation.
	 */
	private function assertDeclared(IntegrationProvider $provider, string $operation): void {
		if (method_exists($provider, $operation) === false) {
			throw new NotImplementedException(
				message: sprintf('Provider %s does not support %s()', $provider->getId(), $operation)
			);
		}
	}//end assertDeclared()

	/**
	 * Whether the operation is called with the owning ObjectRef rather than register, schema and id.
	 *
	 * @param IntegrationProvider      $provider The provider.
	 * @param array{0: object, 1: string} $method   The provider and its operation as a callable.
	 *
	 * @return bool True when the provider takes the ref.
	 */
	private function takesRef(IntegrationProvider $provider, array $method): bool {
		if ($provider instanceof RefIntegrationProvider) {
			return true;
		}

		return ($provider instanceof LegacyIntegrationProvider === false
			&& $this->form->takesObject(target: $method, parameterClass: ObjectRef::class) === true);
	}//end takesRef()
}//end class
