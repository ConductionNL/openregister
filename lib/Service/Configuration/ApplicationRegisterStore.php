<?php

/**
 * Finds, creates and reconciles the register an `application` configuration import declares.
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
 * @spec openspec/specs/data-import-export/spec.md
 */

namespace OCA\OpenRegister\Service\Configuration;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterListing;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use Psr\Log\LoggerInterface;

/**
 * Finds the application register by slug, or creates it. On re-import the existing
 * register's title, description and schema ids are refreshed, without the ids a
 * freshly imported same-slug schema shadows.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class ApplicationRegisterStore {

	/**
	 * Constructor.
	 *
	 * @param RegisterMapperInterface $registerMapper Finds, creates and updates the application register.
	 * @param SchemaMapperInterface   $schemaMapper   Loads a listed schema to compare its slug.
	 * @param LoggerInterface         $logger         Diagnostics.
	 */
	public function __construct(
		private readonly RegisterMapperInterface $registerMapper,
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The application register: the existing one reconciled, else a new one.
	 *
	 * @param array<string, mixed> $details The register slug, schemas and schema ids.
	 *
	 * @return Register The register.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function findOrCreate(array $details): Register {
		$existingRegister = $this->existingApplicationRegister(slug: $details['slug']);

		$register = null;
		if ($existingRegister !== null) {
			$register = $this->reconcile(register: $existingRegister, details: $details);
		}

		if ($register === null) {
			$register = $this->createApplicationRegister(details: $details);
		}

		return $register;
	}//end findOrCreate()

	/**
	 * The register with the application register's slug in the active organisation, if any.
	 *
	 * @param mixed $slug The application register slug.
	 *
	 * @return Register|null The existing register, or null.
	 */
	private function existingApplicationRegister(mixed $slug): ?Register {
		// Idempotent lookup on (slug, organisationId). The find cache on
		// RegisterMapper already keys by slug, so this is cheap.
		// Use findAll with filters so we can scope to organisation explicitly
		// without relying on session-derived multi-tenancy (the import path
		// may run under a system context where the active org is null).
		$existingRegisters = $this->registerMapper->findListed(
			listing: new RegisterListing(query: new ListQuery(limit: 1, offset: 0, filters: ['slug' => $slug]), multitenancy: true)
		);
		if (count($existingRegisters) > 0) {
			return $existingRegisters[0];
		}

		return null;
	}//end existingApplicationRegister()

	/**
	 * Create the register an `application` configuration declares.
	 *
	 * @param array<string, mixed> $details The slug, title, description and saved schema ids.
	 *
	 * @return Register
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function createApplicationRegister(array $details): Register {
		$register = $this->registerMapper->createFromArray(
			object: [
				'title' => $details['title'],
				'description' => $details['description'] ?? '',
				'slug' => $details['slug'],
				'schemas' => $details['schemaIds'],
				'source' => 'import',
			]
		);

		$this->logApplicationRegisterCreated(register: $register, details: $details);

		return $register;
	}//end createApplicationRegister()

	/**
	 * Log, at info level, that an application register was created.
	 *
	 * @param Register $register The created register.
	 * @param array    $details  The register details, with `slug` and `schemaIds`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function logApplicationRegisterCreated(Register $register, array $details): void {
		// Info: a register was CREATED. Structural and rare.
		$this->logger->info(
			message: '[ImportHandler] Auto-Register created from x-openregister.type=application',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'registerId' => $register->getId(),
				'slug' => $details['slug'],
				'schemaIds' => $details['schemaIds'],
			]
		);
	}//end logApplicationRegisterCreated()

	/**
	 * Refresh an existing application register on re-import.
	 *
	 * The title and description are refreshed, and the freshly imported
	 * (app-owned) schema ids are unioned in after pruning any listed id that a
	 * new schema with the same slug now shadows. That self-heals a register
	 * that, before the cross-app slug-collision fix, had a FOREIGN app's
	 * same-slug schema bound into it (e.g. pipelinq's 'conversation' #701
	 * living in hermiq's register): once the app imports its OWN
	 * 'conversation', the foreign shadow is dropped so a slug resolves
	 * unambiguously to the app's own schema.
	 *
	 * @param Register             $register The existing register.
	 * @param array<string, mixed> $details  The slug, title, description, schemas and saved schema ids.
	 *
	 * @return Register The updated register.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function reconcile(Register $register, array $details): Register {
		$unionSchemaIds = $this->applyApplicationDetails(register: $register, details: $details);
		$register       = $this->registerMapper->update($register);

		$this->logger->debug(
			message: '[ImportHandler] Auto-Register reconciled (idempotent re-import)',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'registerId' => $register->getId(),
				'slug' => $details['slug'],
				'unionSchemaIds' => $unionSchemaIds,
			]
		);

		return $register;
	}//end reconcile()

	/**
	 * Set an application register's title, description and schemas from the import details.
	 *
	 * The schemas become the register's own (unshadowed) ones plus every new one.
	 *
	 * @param Register $register The existing register, changed in place.
	 * @param array    $details  The details: title, description and schemaIds.
	 *
	 * @return array The schema ids now set on the register.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function applyApplicationDetails(Register $register, array $details): array {
		$register->setTitle($details['title']);
		if ($details['description'] !== null) {
			$register->setDescription($details['description']);
		}

		$unionSchemaIds = $this->unshadowedSchemaIds(register: $register, details: $details);
		foreach ($details['schemaIds'] as $newId) {
			if (in_array($newId, $unionSchemaIds, true) === false) {
				$unionSchemaIds[] = $newId;
			}
		}

		$register->setSchemas($unionSchemaIds);
		return $unionSchemaIds;
	}//end applyApplicationDetails()

	/**
	 * A register's listed schema ids, without those a freshly imported schema shadows.
	 *
	 * A listed id is shadowed when its schema's slug matches a newly imported
	 * schema (case-insensitively) but its id differs. An id whose schema
	 * cannot be loaded is kept: there is nothing to compare it against.
	 *
	 * @param Register             $register The existing register.
	 * @param array<string, mixed> $details  The register slug and the imported schemas.
	 *
	 * @return array<int, int>
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function unshadowedSchemaIds(Register $register, array $details): array {
		$newSlugToId = $this->importedSchemaIdsBySlug(schemas: $details['schemas']);

		$kept = [];
		foreach ($register->getSchemas() as $currentId) {
			$currentId = (int)$currentId;
			$shadowed = $this->shadowedListing(schemaId: $currentId, newSlugToId: $newSlugToId);
			if ($shadowed === null) {
				$kept[] = $currentId;
				continue;
			}

			$this->logPrunedShadowedSchema(registerSlug: $details['slug'], shadowed: $shadowed);
		}

		return $kept;
	}//end unshadowedSchemaIds()

	/**
	 * The imported schema ids by lower-cased slug, for the schemas that have both.
	 *
	 * @param array $schemas The imported schemas.
	 *
	 * @return array<string, int> Lower(slug) => id.
	 */
	private function importedSchemaIdsBySlug(array $schemas): array {
		$newSlugToId = [];
		foreach ($schemas as $schema) {
			if ($schema instanceof Schema && $schema->getId() !== null && $schema->getSlug() !== null) {
				$newSlugToId[strtolower($schema->getSlug())] = (int)$schema->getId();
			}
		}

		return $newSlugToId;
	}//end importedSchemaIdsBySlug()

	/**
	 * A listed schema id a freshly imported schema shadows: same slug (case-insensitively), other id.
	 *
	 * An id whose schema cannot be loaded is kept: there is nothing to compare it against.
	 *
	 * @param int                $schemaId    The listed schema id.
	 * @param array<string, int> $newSlugToId The imported schema ids by lower-cased slug.
	 *
	 * @return array{id: int, slug: string, by: int}|null The shadowed listing, or null when the id is kept.
	 */
	private function shadowedListing(int $schemaId, array $newSlugToId): ?array {
		$existingSlug = $this->listedSchemaSlug(schemaId: $schemaId);
		$shadowedBy = $newSlugToId[strtolower((string)$existingSlug)] ?? null;
		if ($existingSlug === null || $shadowedBy === null || $shadowedBy === $schemaId) {
			return null;
		}

		return ['id' => $schemaId, 'slug' => $existingSlug, 'by' => $shadowedBy];
	}//end shadowedListing()

	/**
	 * The slug of a listed schema, or null when it cannot be loaded.
	 *
	 * @param int $schemaId The listed schema id.
	 *
	 * @return string|null The slug.
	 */
	private function listedSchemaSlug(int $schemaId): ?string {
		try {
			// Import read: the definition serves this step's own work (register-schema-read-rbac).
			return $this->schemaMapper->find($schemaId, _rbac: false, _multitenancy: false)->getSlug();
		} catch (\Throwable $ignore) {
			return null;
		}
	}//end listedSchemaSlug()

	/**
	 * Log a listed schema id pruned in favour of the app-owned schema that shadows it.
	 *
	 * @param mixed                                  $registerSlug The application register slug.
	 * @param array{id: int, slug: string, by: int} $shadowed     The shadowed listing.
	 *
	 * @return void
	 */
	private function logPrunedShadowedSchema(mixed $registerSlug, array $shadowed): void {
		$this->logger->debug(
			message: sprintf(
				"[ImportHandler] Auto-Register '%s': pruning shadowed schema id %d (slug '%s') in favour of app-owned id %d",
				$registerSlug,
				$shadowed['id'],
				$shadowed['slug'],
				$shadowed['by']
			),
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
	}//end logPrunedShadowedSchema()
}//end class
