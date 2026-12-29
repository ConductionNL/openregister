<?php

/**
 * OpenRegister RegisterResolverService
 *
 * Central public service that turns IAppConfig keys of the form
 * `<context>_register` / `<context>_schema` (or grandfathered `register`
 * / `schema`) into either bare slug/UUID strings or hydrated Register
 * and Schema entities. Replaces the ad-hoc `getValueString` + manual
 * mapper lookup pattern observed across opencatalogi, pipelinq and
 * docudesk (13 call sites at audit time, 2026-05-03).
 *
 * The service is multi-tenant aware (the underlying mappers already
 * call `applyOrganisationScope`), supports an explicit
 * organisationUuid override for cross-tenant admin tooling, and caches
 * resolved entities at request scope so a single request only hits the
 * mapper once per (appId, configKey, organisationUuid) tuple.
 *
 * Naming convention documented in `docs/services/register-resolver.md`
 * and in `openspec/changes/register-resolver-service/spec.md`.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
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

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Resolver\Exception\MissingConfigException;
use OCA\OpenRegister\Service\Resolver\Exception\PropertyNotFoundException;
use OCA\OpenRegister\Service\Resolver\Exception\RegisterNotFoundException;
use OCA\OpenRegister\Service\Resolver\Exception\SchemaNotFoundException;
use OCA\OpenRegister\Service\Resolver\ActiveTenantWatch;
use OCA\OpenRegister\Service\Resolver\RegisterSchemaPair;
use OCA\OpenRegister\Service\Resolver\TenantScopedEntityFinder;
use OCP\IAppConfig;

/**
 * Resolve `<context>_register` / `<context>_schema` app-config keys to
 * Register / Schema entities, with request-scoped caching and
 * multi-tenant awareness.
 *
 * @spec openspec/specs/register-resolver-service/spec.md
 */
final class RegisterResolverService implements RegisterResolverServiceInterface {

	/**
	 * Request-scoped cache for resolved Register entities.
	 *
	 * Keyed by "{appId}:{configKey}:{organisationUuid|''}". Per-request
	 * lifetime — clear on tenant switch via clearCache().
	 *
	 * @var array<string, Register>
	 */
	private array $registerCache = [];

	/**
	 * Request-scoped cache for resolved Schema entities.
	 *
	 * Keyed by "{appId}:{configKey}:{organisationUuid|''}". Per-request
	 * lifetime — clear on tenant switch via clearCache().
	 *
	 * @var array<string, Schema>
	 */
	private array $schemaCache = [];

	/**
	 * The tenant-scoped register and schema fetches.
	 *
	 * @var TenantScopedEntityFinder
	 */
	private readonly TenantScopedEntityFinder $finder;

	/**
	 * Wire the resolver against the canonical OR mappers + IAppConfig.
	 *
	 * @param IAppConfig $appConfig The app config store.
	 * @param RegisterSchemaMappers $mappers The register and schema mappers.
	 * @param ActiveTenantWatch $tenant The active-tenant watch; a switch drops both caches.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		RegisterSchemaMappers $mappers,
		private readonly ActiveTenantWatch $tenant,
	) {
		$this->finder = new TenantScopedEntityFinder(mappers: $mappers);
	}//end __construct()

	/**
	 * Read the configured slug/UUID/name of a lookup from app config.
	 *
	 * @param ConfigLookup $lookup The app, config key and fallback to read.
	 *
	 * @return string The configured value, else the lookup's fallback.
	 *
	 * @throws MissingConfigException If the config is unset and no default was provided.
	 *
	 * @spec openspec/specs/register-resolver-service/spec.md
	 *   (Requirement: resolveRegisterId)
	 */
	public function lookupId(ConfigLookup $lookup): string {
		$value = $this->appConfig->getValueString($lookup->appId, $lookup->configKey, '');
		if ($value !== '') {
			return $value;
		}

		return $this->defaultOrThrow(lookup: $lookup);
	}//end lookupId()

	/**
	 * The caller's fallback for an unset config key, or the missing-config failure.
	 *
	 * @param ConfigLookup $lookup The lookup whose config key was unset.
	 *
	 * @return string The non-empty fallback.
	 *
	 * @throws MissingConfigException If no non-empty fallback was provided.
	 */
	private function defaultOrThrow(ConfigLookup $lookup): string {
		if ($lookup->default !== null && $lookup->default !== '') {
			return $lookup->default;
		}

		throw new MissingConfigException(appId: $lookup->appId, configKey: $lookup->configKey);
	}//end defaultOrThrow()

	/**
	 * Resolve a configured register lookup to a hydrated Register entity, cached per request.
	 *
	 * @param ConfigLookup $lookup The app, config key, fallback and explicit tenant.
	 *
	 * @return Register The hydrated Register entity.
	 *
	 * @throws MissingConfigException If config is unset and no default.
	 * @throws RegisterNotFoundException If the value does not resolve in the caller tenant.
	 *
	 * @spec openspec/specs/register-resolver-service/spec.md
	 *   (Requirement: resolveRegister)
	 */
	public function lookupRegister(ConfigLookup $lookup): Register {
		$this->flushOnTenantSwitch();

		$slugOrUuid = $this->lookupId(lookup: $lookup);
		$cacheKey   = $lookup->cacheKey();

		if (isset($this->registerCache[$cacheKey]) === true) {
			return $this->registerCache[$cacheKey];
		}

		$register = $this->finder->register(lookup: $lookup, slugOrUuid: $slugOrUuid);
		$this->registerCache[$cacheKey] = $register;

		return $register;
	}//end lookupRegister()

	/**
	 * Resolve a configured schema lookup to a hydrated Schema entity, cached per request.
	 *
	 * @param ConfigLookup $lookup The app, config key, fallback and explicit tenant.
	 *
	 * @return Schema The hydrated Schema entity.
	 *
	 * @throws MissingConfigException If config is unset and no default.
	 * @throws SchemaNotFoundException If the value does not resolve in the caller tenant.
	 *
	 * @spec openspec/specs/register-resolver-service/spec.md
	 *   (Requirement: resolveSchema)
	 */
	public function lookupSchema(ConfigLookup $lookup): Schema {
		$this->flushOnTenantSwitch();

		$slugOrUuid = $this->lookupId(lookup: $lookup);
		$cacheKey   = $lookup->cacheKey();

		if (isset($this->schemaCache[$cacheKey]) === true) {
			return $this->schemaCache[$cacheKey];
		}

		$schema = $this->finder->schema(lookup: $lookup, slugOrUuid: $slugOrUuid);
		$this->schemaCache[$cacheKey] = $schema;

		return $schema;
	}//end lookupSchema()

	/**
	 * Resolve a schema property by configured identifier: array key, then slug, name or id.
	 *
	 * @param ConfigLookup $schema   The lookup of the schema, with the explicit tenant.
	 * @param ConfigLookup $property The lookup of the property identifier on that schema.
	 *
	 * @return array{0: string, 1: array<string, mixed>} The property key and definition.
	 *
	 * @throws MissingConfigException If either config is unset and no default given.
	 * @throws SchemaNotFoundException If the schema id does not resolve.
	 * @throws PropertyNotFoundException If the property id does not match any property on the schema.
	 *
	 * @spec openspec/specs/register-resolver-service/spec.md
	 *   (Requirement: resolveProperty)
	 */
	public function lookupProperty(ConfigLookup $schema, ConfigLookup $property): array {
		return $this->findProperty(schema: $this->lookupSchema(lookup: $schema), lookup: $property);
	}//end lookupProperty()

	/**
	 * Locate the configured property on a schema by key, then by slug / name / id.
	 *
	 * @param Schema       $schema The resolved schema.
	 * @param ConfigLookup $lookup The lookup of the property identifier.
	 *
	 * @return array{0: string, 1: array<string, mixed>} The property key and definition.
	 *
	 * @throws MissingConfigException If the property config is unset and no default given.
	 * @throws PropertyNotFoundException If no property matches.
	 */
	private function findProperty(Schema $schema, ConfigLookup $lookup): array {
		$propertyId = $this->lookupId(lookup: $lookup);
		$match      = $this->matchProperty(properties: $schema->getProperties(), propertyId: $propertyId);
		if ($match !== null) {
			return $match;
		}

		throw new PropertyNotFoundException(
			config: $lookup->key(),
			resolvedValue: $propertyId,
			schemaIdentifier: $this->schemaIdentifier(schema: $schema),
		);
	}//end findProperty()

	/**
	 * Match a property by array key first (canonical name in property maps), then by slug / name / id.
	 *
	 * @param array<mixed> $properties The schema's property map.
	 * @param string       $propertyId The configured property identifier.
	 *
	 * @return array{0: string, 1: array<string, mixed>}|null The match, or null.
	 */
	private function matchProperty(array $properties, string $propertyId): ?array {
		if (isset($properties[$propertyId]) === true && is_array($properties[$propertyId]) === true) {
			return [$propertyId, $properties[$propertyId]];
		}

		return $this->scanProperties(properties: $properties, propertyId: $propertyId);
	}//end matchProperty()

	/**
	 * Fall back to scanning the property definitions by slug / name / id.
	 *
	 * @param array<mixed> $properties The schema's property map.
	 * @param string       $propertyId The configured property identifier.
	 *
	 * @return array{0: string, 1: array<string, mixed>}|null The match, or null.
	 */
	private function scanProperties(array $properties, string $propertyId): ?array {
		foreach ($properties as $key => $definition) {
			if (is_array($definition) === false) {
				continue;
			}

			if (in_array($propertyId, $this->propertyIdentifiers(definition: $definition), true) === true) {
				return [(string)$key, $definition];
			}
		}

		return null;
	}//end scanProperties()

	/**
	 * The slug, name and id of a property definition, as strings.
	 *
	 * @param array<string, mixed> $definition The property definition.
	 *
	 * @return array<int, string> The candidate identifiers.
	 */
	private function propertyIdentifiers(array $definition): array {
		return [
			(string)($definition['slug'] ?? ''),
			(string)($definition['name'] ?? ''),
			(string)($definition['id'] ?? ''),
		];
	}//end propertyIdentifiers()

	/**
	 * How a schema is named in a property-not-found diagnostic.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return string Its slug, else its UUID, else empty.
	 */
	private function schemaIdentifier(Schema $schema): string {
		return (string)($schema->getSlug() ?? $schema->getUuid() ?? '');
	}//end schemaIdentifier()

	/**
	 * Resolve a register and a schema lookup in a single call.
	 *
	 * The schema slug is resolved among the resolved register's own schemas
	 * first: slugs are unique within a register, not across the instance. See
	 * {@see lookupSchemaInRegister()} for how the tenancy rule is kept.
	 *
	 * @param ConfigLookup $register The lookup of the register.
	 * @param ConfigLookup $schema   The lookup of the schema.
	 *
	 * @return RegisterSchemaPair Pair of resolved entities + raw ids.
	 *
	 * @throws MissingConfigException If either config is unset.
	 * @throws RegisterNotFoundException If the register cannot be resolved.
	 * @throws SchemaNotFoundException If the schema cannot be resolved.
	 *
	 * @spec openspec/specs/register-resolver-service/spec.md
	 *   (Requirement: resolvePair)
	 */
	public function lookupPair(ConfigLookup $register, ConfigLookup $schema): RegisterSchemaPair {
		$registerId = $this->lookupId(lookup: $register);
		$schemaId   = $this->lookupId(lookup: $schema);

		$entity     = $this->lookupRegister(lookup: $register);

		return new RegisterSchemaPair(
			registerId: $registerId,
			schemaId: $schemaId,
			register: $entity,
			schema: $this->lookupSchemaInRegister(lookup: $schema, register: $entity)
		);
	}//end lookupPair()

	/**
	 * The configured schema, looked up inside the register first, cached per request and register.
	 *
	 * The scoped match reads the register's schema list directly and so does not
	 * pass the mapper's tenant filter. It is therefore only taken when the same
	 * tenancy rule as {@see TenantScopedEntityFinder::schema()} admits it: with an explicit
	 * organisation, the schema must not belong to another one; without, the
	 * caller's tenant-filtered lookup must see it by id. Otherwise, and for ids,
	 * uuids and slugs the register lacks, {@see TenantScopedEntityFinder::schema()} answers unchanged.
	 *
	 * @param ConfigLookup $lookup   The lookup of the schema, with the explicit tenant.
	 * @param Register     $register The resolved register of the pair.
	 *
	 * @return Schema The schema.
	 *
	 * @throws MissingConfigException If config is unset and no default.
	 * @throws SchemaNotFoundException If the value does not resolve in the caller tenant.
	 *
	 * @spec openspec/specs/schema-slug-resolution/spec.md
	 */
	private function lookupSchemaInRegister(ConfigLookup $lookup, Register $register): Schema {
		$this->flushOnTenantSwitch();

		$slugOrUuid = $this->lookupId(lookup: $lookup);
		$cacheKey   = $lookup->cacheKey().':in-register:'.(string)$register->getId();

		if (isset($this->schemaCache[$cacheKey]) === true) {
			return $this->schemaCache[$cacheKey];
		}

		$schema = $this->finder->schemaInRegister(lookup: $lookup, slugOrUuid: $slugOrUuid, register: $register)
			?? $this->finder->schema(lookup: $lookup, slugOrUuid: $slugOrUuid);
		$this->schemaCache[$cacheKey] = $schema;

		return $schema;
	}//end lookupSchemaInRegister()

	/**
	 * Enumerate every `<context>_(register|schema)` key set for an app.
	 *
	 * Used by admin UIs and the `openregister:resolver:list` console
	 * command for diagnostics. The bare keys `register` and `schema`
	 * are surfaced as `default_register` / `default_schema` so admin
	 * UIs can flag them as legacy convention.
	 *
	 * @param string $appId Consumer app id.
	 *
	 * @return array<string, string> Map of config-key → raw configured value.
	 *
	 * @spec openspec/specs/register-resolver-service/spec.md
	 *   (Requirement: enumerateAppConfigs)
	 */
	#[\Override]
	public function enumerateAppConfigs(string $appId): array {
		$matches = $this->resolverKeyValues(allValues: $this->appConfig->getAllValues($appId));
		ksort($matches);

		return $matches;
	}//end enumerateAppConfigs()

	/**
	 * Keep the resolver-shaped keys that carry a non-empty value, under their canonical key.
	 *
	 * @param array<mixed> $allValues Every app-config value of the app.
	 *
	 * @return array<string, string> Canonical key → raw configured value.
	 */
	private function resolverKeyValues(array $allValues): array {
		$matches = [];
		foreach ($allValues as $key => $value) {
			$resolved = $this->matchResolverKey(key: $key);
			if ($resolved === null) {
				continue;
			}

			// Skip empty values; an empty IAppConfig string means "unset"
			// in NC and we don't want to advertise it as a configured key.
			$stringValue = (string)$value;
			if ($stringValue !== '') {
				$matches[$resolved] = $stringValue;
			}
		}

		return $matches;
	}//end resolverKeyValues()

	/**
	 * Clear request-scoped caches. Test hook + defensive tenant-switch path.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/register-resolver-service/spec.md
	 *   (Requirement: service MUST cache resolved entities at the request scope — clear hook used
	 *   by flushOnTenantSwitch + by test suites needing a fresh cache between cases.)
	 */
	public function clearCache(): void {
		$this->registerCache = [];
		$this->schemaCache = [];

	}//end clearCache()

	/**
	 * Match a raw config-key string to its canonical resolver key.
	 *
	 * Returns null when the key does not look like a resolver key.
	 * Bare `register` / `schema` are surfaced as `default_register` /
	 * `default_schema` per the documented naming convention.
	 *
	 * @param string $key Raw IAppConfig key.
	 *
	 * @return string|null Canonical resolver-key form, or null if not a resolver key.
	 */
	private function matchResolverKey(string $key): ?string {
		if ($key === 'register') {
			return 'default_register';
		}

		if ($key === 'schema') {
			return 'default_schema';
		}

		if (preg_match('/^[A-Za-z][A-Za-z0-9_-]*_(register|schema|property)$/', $key) === 1) {
			return $key;
		}

		return null;
	}//end matchResolverKey()


	/**
	 * Drop both request-scoped caches when the active tenant changed since the last lookup.
	 *
	 * @return void
	 */
	private function flushOnTenantSwitch(): void {
		if ($this->tenant->switched() === true) {
			$this->clearCache();
		}
	}//end flushOnTenantSwitch()
}//end class
