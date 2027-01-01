<?php

/**
 * ConnectorSourceLookup — find the connector's source object for an
 * external integration provider.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration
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
 * @spec openspec/specs/integration-registry/spec.md#requirement-external-strategy-providers-must-route-through-openconnector
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Support\FleetAppId;
use OCP\AppFramework\Db\DoesNotExistException;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Reads a connector source object, trying every register slug the connector may use.
 *
 * @spec openspec/specs/integration-registry/spec.md#requirement-external-strategy-providers-must-route-through-openconnector
 */
final class ConnectorSourceLookup {

	/**
	 * The schema slug the connector stores its sources under.
	 *
	 * @var string
	 */
	private const SOURCE_SCHEMA = 'source';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container DI container, used to lazily resolve the object service.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Look the source up in each register slug the connector may use.
	 *
	 * This seam replaces `OCA\OpenConnector\Db\SourceMapper`, which ac47457f
	 * deleted in the chain-C OpenRegister cutover (openregister#3562,
	 * openregister#3706). The connector stores a source as an object in its own
	 * register, schema `source`, and reads it with
	 * `ObjectService::find(id, register, schema, _rbac: false, _multitenancy: false)`.
	 * The router does the same.
	 *
	 * The register slug moved with the app id: integriq's `MigrateRegisterSlug`
	 * repair step renames `openconnector` to `integriq`. An instance that has
	 * not run that step still carries the old slug, so the lookup tries every
	 * spelling {@see FleetAppId::candidates()} knows, newest first.
	 *
	 * `find()` matches an object's id, uuid, slug or uri, so a provider may
	 * declare either the source uuid or its slug. This is a server-side routing
	 * read, not a user read: RBAC, multitenancy and the read audit trail are off.
	 *
	 * @param string $sourceId Source uuid or slug.
	 *
	 * @return ObjectEntity|null The source, or null when no register holds it.
	 *
	 * @throws \Throwable When ObjectOperationsInterface cannot be resolved or fails for a
	 *                    reason other than a missing register or object.
	 *
	 * @spec openspec/specs/integration-registry/spec.md#requirement-external-strategy-providers-must-route-through-openconnector
	 */
	public function find(string $sourceId): ?ObjectEntity {
		if ($sourceId === '') {
			return null;
		}

		foreach (FleetAppId::candidates(canonical: 'integriq') as $register) {
			$source = $this->findIn(sourceId: $sourceId, register: $register);
			if ($source !== null) {
				return $source;
			}
		}

		return null;
	}//end find()

	/**
	 * The source in one candidate register, or null when that register does not hold it.
	 *
	 * @param string $sourceId The source's id.
	 * @param string $register The candidate register.
	 *
	 * @return ObjectEntity|null The source, or null.
	 */
	private function findIn(string $sourceId, string $register): ?ObjectEntity {
		$objectService = $this->objectService();
		return $this->absentAsNull(
			read: static fn () => $objectService->find(
				id: $sourceId,
				options: new ObjectFindOptions(register: $register, schema: self::SOURCE_SCHEMA, audit: false),
				_rbac: false,
				_multitenancy: false
			)
		);
	}//end findIn()

	/**
	 * One register's answer to the source lookup, null when it holds none.
	 *
	 * A missing register slug or a missing source both surface as
	 * DoesNotExistException; either way the next spelling may still answer.
	 *
	 * @param callable(): ?ObjectEntity $read The lookup in one register.
	 *
	 * @return ObjectEntity|null The source, or null when absent here.
	 */
	private function absentAsNull(callable $read): ?ObjectEntity {
		try {
			return $read();
		} catch (DoesNotExistException $e) {
			return null;
		}
	}//end absentAsNull()

	/**
	 * The object operations the source lookup reads through.
	 *
	 * @return ObjectOperationsInterface The object service, through its Kernel contract.
	 *
	 * @throws RuntimeException When the container hands back anything else.
	 */
	private function objectService(): ObjectOperationsInterface {
		$objectService = $this->container->get(ObjectOperationsInterface::class);
		if ($objectService instanceof ObjectOperationsInterface === false) {
			throw new RuntimeException('The container did not return an ObjectService.');
		}

		return $objectService;
	}//end objectService()
}//end class
