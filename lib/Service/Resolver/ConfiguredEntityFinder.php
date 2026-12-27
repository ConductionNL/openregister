<?php

/**
 * OpenRegister ConfiguredEntityFinder
 *
 * Fetches the register or schema a resolver config key names, in the
 * caller's tenant or in the explicitly requested one, and turns every miss
 * into the resolver's own not-found failure. Also finds the configured
 * property of a resolved schema. Split out of
 * RegisterResolverService, which keeps the config reading and caching.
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
use OCA\OpenRegister\Service\Resolver\Exception\PropertyNotFoundException;
use OCA\OpenRegister\Service\Resolver\Exception\RegisterNotFoundException;
use OCA\OpenRegister\Service\Resolver\Exception\SchemaNotFoundException;
use OCA\OpenRegister\Service\Schemas\SchemaRefInRegister;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;

/**
 * Tenant-aware fetch of a configured register or schema.
 *
 * Without an explicit organisation the mapper's own tenant filter scopes the
 * fetch. With one, the multitenancy filter is bypassed and the entity is
 * checked here: it must not belong to another organisation.
 *
 * @spec openspec/specs/register-resolver-service/spec.md
 */
final class ConfiguredEntityFinder {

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
	public function findRegister(ConfigLookup $lookup, string $slugOrUuid): Register {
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
	}//end findRegister()

	/**
	 * Fetch the configured schema, in the caller's tenant or the explicitly given one.
	 *
	 * Same tenancy rule as {@see findRegister()}.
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
	public function findSchema(ConfigLookup $lookup, string $slugOrUuid): Schema {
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
	}//end findSchema()

	/**
	 * The configured schema among the register's own schemas first, else the global lookup.
	 *
	 * The scoped match reads the register's schema list directly and so does not
	 * pass the mapper's tenant filter. It is therefore only taken when the same
	 * tenancy rule as {@see findSchema()} admits it: with an explicit
	 * organisation, the schema must not belong to another one; without, the
	 * caller's tenant-filtered lookup must see it by id. Otherwise, and for ids,
	 * uuids and slugs the register lacks, {@see findSchema()} answers unchanged.
	 *
	 * @param ConfigLookup $lookup     The lookup, with the explicit tenant.
	 * @param string       $slugOrUuid The configured slug or UUID.
	 * @param Register     $register   The register.
	 *
	 * @return Schema The schema.
	 *
	 * @throws SchemaNotFoundException If the value does not resolve in the caller tenant.
	 *
	 * @spec openspec/specs/schema-slug-resolution/spec.md
	 */
	public function findSchemaInRegister(ConfigLookup $lookup, string $slugOrUuid, Register $register): Schema {
		return $this->admittedInRegister(lookup: $lookup, slugOrUuid: $slugOrUuid, register: $register)
			?? $this->findSchema(lookup: $lookup, slugOrUuid: $slugOrUuid);
	}//end findSchemaInRegister()

	/**
	 * The configured property of a resolved schema, by key first, then by slug / name / id.
	 *
	 * @param Schema       $schema     The resolved schema.
	 * @param ConfigLookup $lookup     The lookup the property identifier came from.
	 * @param string       $propertyId The configured property identifier.
	 *
	 * @return array{0: string, 1: array<string, mixed>} The property key and definition.
	 *
	 * @throws PropertyNotFoundException If no property matches.
	 *
	 * @spec openspec/specs/register-resolver-service/spec.md
	 */
	public function findProperty(Schema $schema, ConfigLookup $lookup, string $propertyId): array {
		return (new SchemaPropertyMatcher())->find(schema: $schema, propertyId: $propertyId, config: $lookup->key());
	}//end findProperty()

	/**
	 * The register's own schema carrying the slug, when the tenancy rule admits it; else null.
	 *
	 * @param ConfigLookup $lookup     The lookup, with the explicit tenant.
	 * @param string       $slugOrUuid The configured slug or UUID.
	 * @param Register     $register   The register.
	 *
	 * @return Schema|null The admitted schema, or null to fall back to the global lookup.
	 */
	private function admittedInRegister(ConfigLookup $lookup, string $slugOrUuid, Register $register): Schema|null {
		$scoped = (new SchemaRefInRegister(schemas: $this->mappers->schemaMapper))->findInRegister(schemaRef: $slugOrUuid, register: $register);
		if ($scoped === null) {
			return null;
		}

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
	}//end admittedInRegister()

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
