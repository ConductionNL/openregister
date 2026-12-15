<?php

/**
 * Metadata hydration and the defaults SaveObject applies before a write.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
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

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;

/**
 * Fills an object's metadata and its always, expression, lifecycle and property defaults.
 *
 * Every method is described on the implementation of SaveObjectInterface.
 */
interface SaveObjectDefaultsInterface {

	/**
	 * Hydrates object metadata fields based on schema configuration.
	 *
	 * This method uses the schema configuration to set metadata fields on the object entity
	 * based on the object data. It supports:
	 * - Simple field mapping using dot notation paths (e.g., 'contact.email', 'title')
	 * - Twig-like concatenation for combining multiple fields (e.g., '{{ voornaam }} {{ tussenvoegsel }} {{ achternaam }}')
	 * - All metadata fields: name, description, summary, image, slug
	 *
	 * Schema configuration example:
	 * ```json
	 * {
	 *   "objectNameField": "{{ voornaam }} {{ tussenvoegsel }} {{ achternaam }}",
	 *   "objectDescriptionField": "beschrijving",
	 *   "objectSummaryField": "beschrijvingKort",
	 *   "objectImageField": "afbeelding",
	 *   "objectSlugField": "naam"
	 * }
	 * ```
	 *
	 * This method is public to support both individual saves and bulk save operations.
	 * During bulk imports, it's called from SaveObjects for each object to ensure consistent
	 * metadata extraction across all import paths.
	 *
	 * @param ObjectEntity $entity The entity to hydrate
	 * @param Schema $schema The schema containing the configuration
	 *
	 * @see website/docs/developers/import-flow.md for complete import flow documentation
	 * @see website/docs/core/schema.md for schema configuration details
	 *
	 * @return void
	 *
	 * @psalm-return   void
	 * @phpstan-return void
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)  Complex metadata extraction from multiple sources
	 * @SuppressWarnings(PHPMD.NPathComplexity)       Multiple field types and formats require branching
	 * @SuppressWarnings(PHPMD.ExcessiveMethodLength) Comprehensive metadata hydration logic
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	public function hydrateObjectMetadata(ObjectEntity $entity, Schema $schema): void;

	/**
	 * Applies defaults with defaultBehavior: "always" BEFORE validation.
	 *
	 * This method is called from ObjectService before validation to ensure that
	 * computed/derived properties with defaultBehavior: "always" are set before
	 * validation runs. This allows properties like "dienstType" to be automatically
	 * populated from "type" even when the payload contains an invalid value.
	 *
	 * @param Schema $schema The schema containing property definitions.
	 * @param array $data The object data to transform.
	 *
	 * @return array The transformed data with "always" defaults applied.
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) Default value resolution requires template + type branching
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	public function applyAlwaysDefaults(Schema $schema, array $data): array;

	/**
	 * Evaluate the schema's expression defaults for an object being CREATED.
	 *
	 * Called from ObjectService beside {@see SaveObject::applyAlwaysDefaults()} and
	 * for the same reason: a derived value has to exist before validation, or
	 * a property that is both required and derived can never be created.
	 *
	 * CREATE ONLY. A default is what a value starts as. Re-deriving it on every
	 * update would silently overwrite what a caseworker typed, which is a
	 * calculation and is a different annotation.
	 *
	 * The resolver is built here from this handler's own session rather than
	 * injected, because adding a constructor parameter to this class would
	 * change the positional signature ten unit tests construct it by. It holds
	 * no state between calls, so building it per create costs an object.
	 *
	 * @param Schema $schema The schema being written against.
	 * @param array<string, mixed> $data The object being created.
	 *
	 * @return array<string, mixed> The object with the derived defaults written onto it.
	 *
	 * @throws \RuntimeException When an expression cannot be evaluated; the create is refused (HTTP 422).
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function applyExpressionDefaults(Schema $schema, array $data): array;

	/**
	 * Auto-seed the lifecycle field from the parent on the CREATE path.
	 *
	 * When the schema declares an object-form `x-openregister-lifecycle.initial`
	 * (`{ from, field }`) and the lifecycle field is absent/null/empty, this
	 * resolves the parent reference from `data[initial.from]`, loads the parent
	 * through the standard read path (RBAC + multitenancy apply), and sets the
	 * lifecycle field to the parent's `initial.field` value. It runs BEFORE
	 * schema validation so a `required` lifecycle `$ref` field passes on a
	 * seeded create. Called from ObjectService only on the create path — never
	 * on update.
	 *
	 * Rules (design: `initial` object-form + auto-seed on create):
	 * - Empty-field-only: an explicitly provided value is NEVER overwritten.
	 * - Fail-soft no-op (debug log) when the parent ref is empty, the parent
	 *   cannot be loaded, or the parent's `initial.field` value is empty.
	 * - The legacy literal-string `initial` form is NOT auto-seeded (no static
	 *   behaviour change).
	 * - Dispatches no `ObjectTransitionedEvent` — this is initialisation.
	 *
	 * @param Schema $schema The schema whose annotation drives the seed.
	 * @param array $data The incoming object data (create payload).
	 *
	 * @return array The data, with the lifecycle field seeded when applicable.
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) Each guard is a distinct fail-soft no-op branch required by the spec.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function seedLifecycleFieldOnCreate(Schema $schema, array $data): array;

	/**
	 * Apply property default values to a data array (for use in bulk save paths).
	 *
	 * This is the public counterpart to setDefaultValues() that can work without
	 * an ObjectEntity. It applies defaults based on defaultBehavior settings and
	 * renders templates using MetadataHydrationHandler's processTwigLikeTemplate().
	 *
	 * @param Schema $schema The schema containing property definitions.
	 * @param array $data The object data to apply defaults to.
	 *
	 * @return array The data with defaults applied.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	public function applyPropertyDefaults(Schema $schema, array $data): array;
}//end interface
