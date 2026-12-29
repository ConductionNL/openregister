<?php

/**
 * The slug rules for seed objects: which slug a seed is looked up and stored by, and its suffixed copy.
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

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Configuration;

use OCA\OpenRegister\Db\MagicMapper\SeedSlugRoutingInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugSeedInterface;
use OCA\OpenRegister\Service\Object\SaveObject\SlugRequest;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Decides the slug a seed object is looked up and stored by.
 *
 * A schema with managed slugs stores the normalised slug its slug source gives,
 * so a seed is looked up by that same candidate. On a schema with
 * `objectSlugSuffix` a first import may have stored a seed under a suffixed
 * slug (`<slug>-<14 digits>`); a uuid-less seed then finds that copy instead
 * of creating another one.
 *
 * Moved out of ImportHandler unchanged. The handler and mapper are set on the
 * import after it is built, so the import makes one of these when it needs it.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class SeedSlugs
{

	/**
	 * Constructor.
	 *
	 * @param ObjectSlugSeedInterface|null  $slugHandler   The slug handler, or null when slugs are not managed.
	 * @param SeedSlugRoutingInterface|null $routingMapper The object mapper that finds stored seeds, or null when not set.
	 */
	public function __construct(
		private readonly ?ObjectSlugSeedInterface $slugHandler,
		private readonly ?SeedSlugRoutingInterface $routingMapper
	) {
	}//end __construct()

	/**
	 * The object a seed already exists as: the one found by uuid or slug, else a suffixed copy.
	 *
	 * @param ObjectEntity|null $found  What the uuid or slug lookup found.
	 * @param SeedDataObject    $object The seed object, with the schema and register it is imported into.
	 *
	 * @return ObjectEntity|null The existing object, or null when the seed is new.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function orSuffixedSeed(?ObjectEntity $found, SeedDataObject $object): ?ObjectEntity {
		if ($found !== null || $this->mayHaveSuffixedSlug(object: $object) === false) {
			return $found;
		}

		return $this->findSuffixedSeed(object: $object, register: $object->register);
	}//end orSuffixedSeed()

	/**
	 * The slug to look a uuid-less seed object up by.
	 *
	 * A schema with managed slugs stores the normalised slug, so the raw seed
	 * slug or title (`School De Linde`) would never find the object it created
	 * on the previous import; the lookup uses the same candidate the save does:
	 * an explicit seed `slug`, else the schema's configured slug source.
	 *
	 * @param SeedDataObject $object The seed object: its data, its slug (else its title) and its schema.
	 *
	 * @return string The slug to look up.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function seedLookupSlug(SeedDataObject $object): string {
		$slug = (string)$object->slug;
		if ($this->slugHandler === null || $this->slugHandler->isManaged(schema: $object->schema) === false) {
			return $slug;
		}

		$candidate = $this->slugHandler->clientCandidate(clientSlug: $this->seedClientSlug(objectData: $object->data))
			?? $this->slugHandler->candidate(
				objectData: self::withoutSeedMetadataKeys(objectData: $object->data, schema: $object->schema),
				schema: $object->schema
			);

		return ($candidate ?? $slug);
	}//end seedLookupSlug()

	/**
	 * Set the slug of a new seed object.
	 *
	 * A schema with managed slugs decides it through the one slug handler, so a seed
	 * cannot take a slug another live object holds; without the handler the seed slug
	 * is set as before.
	 *
	 * @param ObjectEntity   $entity The object being seeded.
	 * @param SeedDataObject $object The seed object: its data, schema and the slug it carries.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function applySeedSlug(ObjectEntity $entity, SeedDataObject $object): void {
		if ($this->slugHandler === null) {
			$entity->setSlug($object->slug);
			return;
		}

		$clientSlug = $this->seedClientSlug(objectData: $object->data);
		$this->slugHandler->applyOnSeed(request: new SlugRequest(entity: $entity, schema: $object->schema, clientSlug: $clientSlug));
	}//end applySeedSlug()

	/**
	 * Remove the seed format's top-level `uuid` and `slug` from an object's data.
	 *
	 * A seed object carries its uuid and slug at the top level; the importer
	 * reads them for the idempotency lookup and sets them as object metadata.
	 * Left in the data, MagicMapper discards them as undeclared and logs a
	 * warning for every seeded object on every import. A schema that declares
	 * a `uuid` or `slug` property keeps it as data.
	 *
	 * @param array  $objectData The seed object's data.
	 * @param Schema $schema     The schema the object is written to.
	 *
	 * @return array The data without the undeclared metadata keys.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-seed-metadata-keys-are-not-stored-as-data
	 */
	public static function withoutSeedMetadataKeys(array $objectData, Schema $schema): array {
		$declared = $schema->getProperties();

		foreach (['uuid', 'slug'] as $metaKey) {
			if (array_key_exists($metaKey, $declared) === false) {
				unset($objectData[$metaKey]);
			}
		}

		return $objectData;
	}//end withoutSeedMetadataKeys()

	/**
	 * Whether a seed may be stored under a suffixed slug: it carries no uuid and has a register.
	 *
	 * @param SeedDataObject $object The seed object.
	 *
	 * @return bool True when the suffixed-slug lookup applies.
	 */
	private function mayHaveSuffixedSlug(SeedDataObject $object): bool {
		return isset($object->data['uuid']) === false && $object->register !== null;
	}//end mayHaveSuffixedSlug()

	/**
	 * A uuid-less seed object stored under a suffixed slug (`<slug>-<14 digits>`), if there is one.
	 *
	 * On a schema with `objectSlugSuffix`, a first import whose slug was held by another object
	 * stored the seed under the suffixed slug; the plain slug lookup does not find it, and
	 * the next import would copy it again.
	 *
	 * @param SeedDataObject $object   The seed object, with the schema it is imported into.
	 * @param Register       $register The register it is imported into.
	 *
	 * @return ObjectEntity|null The object, or null when none is stored under a suffixed variant.
	 */
	private function findSuffixedSeed(SeedDataObject $object, Register $register): ?ObjectEntity {
		$candidate = $this->suffixedSeedCandidate(object: $object);
		if ($candidate === null) {
			return null;
		}

		return $this->firstLiveSuffixedSeed(
			candidate: $candidate,
			table: new RegisterSchema(register: $register, schema: $object->schema)
		);
	}//end findSuffixedSeed()

	/**
	 * The first live object in the table stored under a suffixed variant of the candidate slug.
	 *
	 * @param string         $candidate The slug the seed would have had before its suffix.
	 * @param RegisterSchema $table     The register and schema it is imported into.
	 *
	 * @return ObjectEntity|null The object, or null when none is stored under a suffixed variant.
	 */
	private function firstLiveSuffixedSeed(string $candidate, RegisterSchema $table): ?ObjectEntity {
		// `<base>-` of a suffixed variant, the base being cut to fit the column.
		$prefix = substr($this->slugHandler->withSuffix(slug: $candidate, stamp: '00000000000000'), 0, -14);
		foreach ($this->routingMapper->findSlugsByPrefix(table: $table, prefix: $prefix) as $match) {
			if ($this->slugHandler->isSuffixOf(slug: $match['slug'], candidate: $candidate) === false) {
				continue;
			}

			$found = $this->findLiveSeed(uuid: $match['uuid'], table: $table);
			if ($found !== null) {
				return $found;
			}
		}

		return null;
	}//end firstLiveSuffixedSeed()

	/**
	 * The slug a uuid-less seed would have been stored under before its suffix, when its schema suffixes slugs.
	 *
	 * @param SeedDataObject $object The seed object, with the schema it is imported into.
	 *
	 * @return string|null The candidate slug, or null when the schema does not manage suffixed slugs or the seed has no slug source.
	 */
	private function suffixedSeedCandidate(SeedDataObject $object): ?string {
		$objectData = $object->data;
		$schema = $object->schema;
		if ($this->managesSuffixedSeedSlugs(schema: $schema) === false) {
			return null;
		}

		return $this->slugHandler->clientCandidate(clientSlug: $this->seedClientSlug(objectData: $objectData))
			?? $this->slugHandler->candidate(
				objectData: self::withoutSeedMetadataKeys(objectData: $objectData, schema: $schema),
				schema: $schema
			);
	}//end suffixedSeedCandidate()

	/**
	 * Whether a seed's slug in this schema may carry a suffix: the schema suffixes slugs, its slugs are
	 * managed and objects can be looked up.
	 *
	 * @param Schema $schema The schema the seed is imported into.
	 *
	 * @return bool
	 */
	private function managesSuffixedSeedSlugs(Schema $schema): bool {
		$suffixOn = ((($schema->getConfiguration() ?? [])['objectSlugSuffix'] ?? false) === true);
		$managed = ($this->slugHandler !== null && $this->slugHandler->isManaged(schema: $schema) === true);

		return $managed === true && $this->routingMapper !== null && $suffixOn === true;
	}//end managesSuffixedSeedSlugs()

	/**
	 * The live object with this uuid in a register's schema table, whatever the caller may see.
	 *
	 * @param string         $uuid  The object's uuid.
	 * @param RegisterSchema $table The register and schema it is stored in.
	 *
	 * @return ObjectEntity|null The object, or null when it is gone.
	 */
	private function findLiveSeed(string $uuid, RegisterSchema $table): ?ObjectEntity {
		try {
			return $this->routingMapper->find(
				identifier: $uuid,
				register: $table->register,
				schema: $table->schema,
				includeDeleted: false,
				_rbac: false,
				_multitenancy: false
			);
		} catch (DoesNotExistException $e) {
			return null;
		}
	}//end findLiveSeed()

	/**
	 * The slug a seed object asks for itself: its explicit `slug`, never its title.
	 *
	 * The title only serves the idempotency lookup of a schema without managed
	 * slugs; on a managed schema the configured source (`objectSlugField`,
	 * `@schema.name`) decides, exactly as it does for the same object saved
	 * through the API (#4037).
	 *
	 * @param array $objectData The seed object.
	 *
	 * @return string|null The explicit slug, or null when the seed has none.
	 */
	private function seedClientSlug(array $objectData): ?string {
		$slug = $objectData['slug'] ?? null;
		if (is_scalar($slug) === false || trim((string)$slug) === '') {
			return null;
		}

		return (string)$slug;
	}//end seedClientSlug()
}//end class
