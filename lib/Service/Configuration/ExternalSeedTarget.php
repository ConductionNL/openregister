<?php

/**
 * Points a seed object at the register and schema another app's configuration names.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Configuration;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use Psr\Log\LoggerInterface;

/**
 * Redirects a seed object whose `@self` names another app's configuration.
 *
 * Seed data of one app may reference the registers and schemas of another
 * app's configuration. Such an object is pointed at the register and schema
 * its `@self` slugs name; a slug that names nothing keeps the current target,
 * with a warning.
 *
 * Moved out of ImportHandler unchanged, log messages included.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class ExternalSeedTarget
{

	/**
	 * Constructor.
	 *
	 * @param RegisterMapperInterface $registerMapper Finds the named register.
	 * @param SchemaMapperInterface   $schemaMapper   Finds the named schema.
	 * @param LoggerInterface         $logger         The logger.
	 */
	public function __construct(
		private readonly RegisterMapperInterface $registerMapper,
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly LoggerInterface $logger
	) {
	}//end __construct()

	/**
	 * Point a seed object at the register and schema its `@self` names in another app's configuration.
	 *
	 * This lets seed data of one app reference schemas and registers of
	 * another app's configuration. Only an object whose `@self` names a
	 * `configuration` is redirected.
	 *
	 * @param SeedImport     $seed   The seed pass, positioned on the schema.
	 * @param SeedDataObject $object The seed object.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function resolve(SeedImport $seed, SeedDataObject $object): void {
		$selfData = $object->data['@self'] ?? null;
		if (($selfData['configuration'] ?? null) === null) {
			return;
		}

		$this->logExternalSeedReference(object: $object);
		$this->resolveExternalSeedRegister(object: $object);
		$this->resolveExternalSeedSchema(seed: $seed, object: $object);
	}//end resolve()

	/**
	 * Log that a seed object's `@self` names another app's configuration.
	 *
	 * @param SeedDataObject $object The seed object, whose `@self.configuration` is set.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function logExternalSeedReference(SeedDataObject $object): void {
		$selfData = $object->data['@self'];
		$this->logger->debug(
			message: '[ImportHandler] SeedData object references external configuration',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'config_url' => $selfData['configuration'],
				'register_slug' => $selfData['register'] ?? null,
				'schema_slug' => $selfData['schema'] ?? null,
				'object_title' => $object->data['title'] ?? 'unknown',
			]
		);
	}//end logExternalSeedReference()

	/**
	 * Point a seed object at the register its `@self.register` slug names, when that register exists.
	 *
	 * @param SeedDataObject $object The seed object.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function resolveExternalSeedRegister(SeedDataObject $object): void {
		$slug = $object->data['@self']['register'] ?? null;
		if ($slug === null) {
			return;
		}

		try {
			$this->pointSeedObjectAtRegister(object: $object, slug: $slug);
		} catch (\Exception $e) {
			$this->logger->error(
				message: '[ImportHandler] Failed to resolve external register',
				context: ['file' => __FILE__, 'line' => __LINE__, 'slug' => $slug, 'error' => $e->getMessage()]
			);
		}
	}//end resolveExternalSeedRegister()

	/**
	 * Point a seed object at the register a slug names; a slug no register has leaves it as it is.
	 *
	 * @param SeedDataObject $object The seed object.
	 * @param string         $slug   The register slug from its `@self`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function pointSeedObjectAtRegister(SeedDataObject $object, string $slug): void {
		$register = $this->externalSeedRegister(slug: $slug);
		if ($register === null) {
			return;
		}

		$object->register = $register;
		$object->registerId = $object->register->getId();
		$this->logger->debug(
			message: '[ImportHandler] Resolved external register for seedData object',
			context: ['file' => __FILE__, 'line' => __LINE__, 'slug' => $slug, 'id' => $object->registerId, 'title' => $object->register->getTitle()]
		);
	}//end pointSeedObjectAtRegister()

	/**
	 * The register a slug names, or null with a warning when no register has it.
	 *
	 * @param string $slug The register slug.
	 *
	 * @return Register|null The register.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function externalSeedRegister(string $slug): ?Register {
		$slugToIdMap = $this->registerMapper->getSlugToIdMap();
		if (isset($slugToIdMap[$slug]) === false) {
			$this->logger->warning(
				message: '[ImportHandler] External register not found - using default',
				context: ['file' => __FILE__, 'line' => __LINE__, 'requested_slug' => $slug, 'available_slugs' => array_keys($slugToIdMap)]
			);
			return null;
		}

		return $this->registerMapper->find(id: $slugToIdMap[$slug], _rbac: false, _multitenancy: false);
	}//end externalSeedRegister()

	/**
	 * Point a seed object at the schema its `@self.schema` slug names, when that schema exists.
	 *
	 * @param SeedImport     $seed   The seed pass, positioned on the schema.
	 * @param SeedDataObject $object The seed object.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function resolveExternalSeedSchema(SeedImport $seed, SeedDataObject $object): void {
		$slug = $object->data['@self']['schema'] ?? null;
		if ($slug === null) {
			return;
		}

		try {
			$this->pointSeedObjectAtSchema(seed: $seed, object: $object);
		} catch (\Exception $e) {
			$this->logger->error(
				message: '[ImportHandler] Failed to resolve external schema',
				context: ['file' => __FILE__, 'line' => __LINE__, 'slug' => $slug, 'error' => $e->getMessage()]
			);
		}
	}//end resolveExternalSeedSchema()

	/**
	 * Point a seed object at the schema its `@self.schema` slug names; an unknown slug keeps the current schema.
	 *
	 * @param SeedImport     $seed   The seed pass, positioned on the schema.
	 * @param SeedDataObject $object The seed object, whose `@self.schema` is set.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function pointSeedObjectAtSchema(SeedImport $seed, SeedDataObject $object): void {
		$slug = $object->data['@self']['schema'];
		$schema = $this->externalSeedSchema(seed: $seed, slug: $slug);
		if ($schema === null) {
			return;
		}

		$object->schema = $schema;
		$this->logger->debug(
			message: '[ImportHandler] Resolved external schema for seedData object',
			context: ['file' => __FILE__, 'line' => __LINE__, 'slug' => $slug, 'id' => $object->schema->getId(), 'title' => $object->schema->getTitle()]
		);
	}//end pointSeedObjectAtSchema()

	/**
	 * The stored schema a slug names, or null with a warning when no schema has it.
	 *
	 * @param SeedImport $seed The seed pass, positioned on the current schema.
	 * @param string     $slug The schema slug.
	 *
	 * @return Schema|null The schema.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function externalSeedSchema(SeedImport $seed, string $slug): ?Schema {
		$externalSchemas = $this->schemaMapper->findBySlug(slug: $slug, query: new ListQuery(limit: 1, offset: 0), _multitenancy: false, _rbac: false);
		if (empty($externalSchemas) === true) {
			$this->logger->warning(
				message: '[ImportHandler] External schema not found - using current schema',
				context: ['file' => __FILE__, 'line' => __LINE__, 'requested_slug' => $slug, 'current_schema' => $seed->schemaSlug]
			);
			return null;
		}

		return $externalSchemas[0];
	}//end externalSeedSchema()
}//end class
