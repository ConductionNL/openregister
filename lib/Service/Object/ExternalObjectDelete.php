<?php

/**
 * OpenRegister External Object Delete
 *
 * Deletes an object of a schema backed by an object-source provider (virtual register).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Handler
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ObjectSource\SourcedTable;
use OCP\AppFramework\Db\DoesNotExistException;
use RuntimeException;

/**
 * Hard-deletes an external row through its writable object-source provider.
 *
 * Built by DeleteObject from its own recording and delegate bundles.
 */
final class ExternalObjectDelete {

	/**
	 * ExternalObjectDelete constructor
	 *
	 * @param DeletionRecording $recording The audit trail and its logger.
	 * @param DeletionDelegates $delegates The object-source registry and the register mapper.
	 */
	public function __construct(
		private readonly DeletionRecording $recording,
		private readonly DeletionDelegates $delegates,
	) {
	}//end __construct()

	/**
	 * Delegate a delete on an object-source schema to its writable provider.
	 *
	 * Preserves the v1 read-only rejection unless the annotation carries
	 * `readOnly: false` AND a writable provider is registered AND the register
	 * resolves. External deletes are hard deletes; zero affected rows surfaces
	 * as the same DoesNotExistException (404) an absent native object produces.
	 *
	 * @param Schema          $schema  The sourced schema, carrying the `x-openregister-object-source` annotation.
	 * @param DeletionRequest $request The register (entity or identifier) and the object id (external key).
	 *
	 * @return bool True when the external row was deleted.
	 *
	 * @throws \RuntimeException When the schema is not writable (v1 rejection).
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When no external row matches the id.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) Fail-closed writable checks require explicit branching
	 * @SuppressWarnings(PHPMD.NPathComplexity)      Fail-closed writable checks require explicit branching
	 */
	public function delete(Schema $schema, DeletionRequest $request): bool {
		$objectSource   = $schema->getObjectSource();
		$provider       = $this->objectSourceProvider(objectSource: $objectSource);
		$registerEntity = $this->delegates->resolveRegister(register: $request->register);
		if ($this->isWritableSource(objectSource: $objectSource, provider: $provider) === false || $registerEntity === null) {
			throw $this->readOnlySourceRefusal(schema: $schema, objectSource: $objectSource);
		}

		$source = new SourcedTable(table: new RegisterSchema(register: $registerEntity, schema: $schema), config: ($objectSource['config'] ?? []));

		// Pre-read for the audit record (best effort).
		$old = $provider->find(source: $source, id: $request->uuid);
		if ($provider->remove(source: $source, id: $request->uuid) === false) {
			throw new DoesNotExistException('No external row matches id ' . $request->uuid);
		}

		$this->recording->audit->externalDelete(old: $old, uuid: $request->uuid);
		return true;
	}//end delete()

	/**
	 * The provider an object-source block names, or null without a registry.
	 *
	 * @param array<string, mixed> $objectSource The schema's object-source block.
	 *
	 * @return \OCA\OpenRegister\Kernel\Contracts\Core\ObjectSourceProviderInterface|null The provider.
	 */
	private function objectSourceProvider(array $objectSource): ?\OCA\OpenRegister\Kernel\Contracts\Core\ObjectSourceProviderInterface {
		if ($this->delegates->objectSourceRegistry === null) {
			return null;
		}

		return $this->delegates->objectSourceRegistry->get((string)$objectSource['provider']);
	}//end objectSourceProvider()

	/**
	 * Whether the schema opted in to writes AND its provider can write.
	 *
	 * @param array<string, mixed> $objectSource The schema's object-source block.
	 * @param mixed                $provider     The provider, or null.
	 *
	 * @return bool
	 *
	 * @phpstan-assert-if-true \OCA\OpenRegister\Service\ObjectSource\WritableObjectSourceProvider $provider
	 */
	private function isWritableSource(array $objectSource, mixed $provider): bool {
		$writableOptIn = (($objectSource['readOnly'] ?? true) === false);
		$writable = ($provider instanceof \OCA\OpenRegister\Service\ObjectSource\WritableObjectSourceProvider);

		return $writableOptIn === true && $writable === true;
	}//end isWritableSource()

	/**
	 * The refusal of a delete on a source that is (for this delete) a read-only projection.
	 *
	 * @param Schema               $schema       The schema.
	 * @param array<string, mixed> $objectSource The schema's object-source block.
	 *
	 * @return RuntimeException The refusal.
	 */
	private function readOnlySourceRefusal(Schema $schema, array $objectSource): RuntimeException {
		return new RuntimeException(
			sprintf(
				'Schema "%s" is a read-only projection of object-source provider "%s"; deletes are not allowed.',
				(string)$schema->getSlug(),
				$objectSource['provider']
			)
		);
	}//end readOnlySourceRefusal()


}//end class
