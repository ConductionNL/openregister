<?php

/**
 * Finds the configured register or schema in the caller's tenant or the explicitly given one.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Resolver
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/register-resolver-service/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Resolver;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ConfigLookup;
use OCA\OpenRegister\Service\RegisterSchemaMappers;
use OCA\OpenRegister\Service\Resolver\Exception\RegisterNotFoundException;
use OCA\OpenRegister\Service\Resolver\Exception\SchemaNotFoundException;
use OCA\OpenRegister\Service\Schemas\SchemaRefInRegister;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;

/**
 * The tenant rule of the register resolver: without an explicit organisation the mappers'
 * own caller-tenant scoping applies; with one, the multitenancy filter is bypassed and the
 * entity's organisation is checked here after the fetch.
 *
 * @spec openspec/specs/register-resolver-service/spec.md
 */
final class TenantScopedEntityFinder {

	/**
	 * Wire the finder against the register and schema mappers.
	 *
	 * @param RegisterSchemaMappers $mappers The register and schema mappers.
	 */
	public function __construct(
		private readonly RegisterSchemaMappers $mappers,
	) {
	}//end __construct()

	/**
	 * Fetch the configured register, in the caller's tenant or the explicitly given one.
	 *
	 * @param ConfigLookup $lookup     The lookup: app, config key and explicit tenant.
	 * @param string       $slugOrUuid The configured slug or UUID.
	 *
	 * @return Register The register.
	 *
	 * @throws RegisterNotFoundException If it does not exist, is ambiguous, or belongs to another organisation.
	 *
	 * @spec openspec/specs/register-resolver-service/spec.md
	 */
	public function register(ConfigLookup $lookup, string $slugOrUuid): Register {
		try {
			if ($lookup->organisationUuid === null) {
				return $this->mappers->registerMapper->find(id: $slugOrUuid);
			}

			$register = $this->mappers->registerMapper->find(id: $slugOrUuid, _multitenancy: false);
			if ($this->ownedElsewhere(owner: $register->getOrganisation(), organisationUuid: $lookup->organisationUuid) === true) {
				throw new RegisterNotFoundException(appId: $lookup->appId, configKey: $lookup->configKey, resolvedValue: $slugOrUuid);
			}
		} catch (DoesNotExistException|MultipleObjectsReturnedException $e) {
			throw new RegisterNotFoundException(appId: $lookup->appId, configKey: $lookup->configKey, resolvedValue: $slugOrUuid, previous: $e);
		}

		return $register;
	}//end register()

	/**
	 * Fetch the configured schema, in the caller's tenant or the explicitly given one.
	 *
	 * @param ConfigLookup $lookup     The lookup: app, config key and explicit tenant.
	 * @param string       $slugOrUuid The configured slug or UUID.
	 *
	 * @return Schema The schema.
	 *
	 * @throws SchemaNotFoundException If it does not exist, is ambiguous, or belongs to another organisation.
	 *
	 * @spec openspec/specs/register-resolver-service/spec.md
	 */
	public function schema(ConfigLookup $lookup, string $slugOrUuid): Schema {
		try {
			if ($lookup->organisationUuid === null) {
				return $this->mappers->schemaMapper->find(id: $slugOrUuid);
			}

			$schema = $this->mappers->schemaMapper->find(id: $slugOrUuid, _multitenancy: false);
			if ($this->ownedElsewhere(owner: $schema->getOrganisation(), organisationUuid: $lookup->organisationUuid) === true) {
				throw new SchemaNotFoundException(appId: $lookup->appId, configKey: $lookup->configKey, resolvedValue: $slugOrUuid);
			}
		} catch (DoesNotExistException|MultipleObjectsReturnedException $e) {
			throw new SchemaNotFoundException(appId: $lookup->appId, configKey: $lookup->configKey, resolvedValue: $slugOrUuid, previous: $e);
		}

		return $schema;
	}//end schema()

	/**
	 * The schema the register admits under this reference, when the caller may see it.
	 *
	 * With an explicit organisation the admitted schema must not belong to another one;
	 * without, it is re-read through the mapper so the caller-tenant scoping applies.
	 *
	 * @param ConfigLookup $lookup     The lookup: app, config key and explicit tenant.
	 * @param string       $slugOrUuid The configured slug or UUID.
	 * @param Register     $register   The register the schema must belong to.
	 *
	 * @return Schema|null The admitted schema, or null when the register admits none the caller may see.
	 *
	 * @spec openspec/specs/register-resolver-service/spec.md
	 */
	public function schemaInRegister(ConfigLookup $lookup, string $slugOrUuid, Register $register): ?Schema {
		$scoped = (new SchemaRefInRegister(schemas: $this->mappers->schemaMapper))->findInRegister(schemaRef: $slugOrUuid, register: $register);
		if ($scoped === null) {
			return null;
		}

		return $this->admittedSchema(lookup: $lookup, scoped: $scoped);
	}//end schemaInRegister()

	/**
	 * The register's schema as the caller may see it: refused when the explicit organisation
	 * does not own it, else re-read through the mapper so the caller-tenant scoping applies.
	 *
	 * @param ConfigLookup $lookup The lookup: app, config key and explicit tenant.
	 * @param Schema       $scoped The schema the register admits under the reference.
	 *
	 * @return Schema|null The admitted schema, or null when the caller may not see it.
	 *
	 * @spec openspec/specs/register-resolver-service/spec.md
	 */
	private function admittedSchema(ConfigLookup $lookup, Schema $scoped): ?Schema {
		if ($lookup->organisationUuid !== null) {
			if ($this->ownedElsewhere(owner: $scoped->getOrganisation(), organisationUuid: $lookup->organisationUuid) === true) {
				return null;
			}

			return $scoped;
		}

		try {
			return $this->mappers->schemaMapper->find(id: (int)$scoped->getId());
		} catch (DoesNotExistException|MultipleObjectsReturnedException $e) {
			return null;
		}
	}//end admittedSchema()

	/**
	 * Whether an entity carries an organisation other than the explicitly requested one.
	 *
	 * An entity without an organisation is not owned elsewhere.
	 *
	 * @param string|null $owner            The entity's organisation uuid.
	 * @param string      $organisationUuid The explicitly requested organisation uuid.
	 *
	 * @return bool True when the entity belongs to another organisation.
	 */
	private function ownedElsewhere(?string $owner, string $organisationUuid): bool {
		return $owner !== null && $owner !== $organisationUuid;
	}//end ownedElsewhere()
}//end class
